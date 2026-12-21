<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Controller;

use Drupal\delta_qa\CmsCore\Campaign;
use Drupal\delta_qa\CmsCore\Exception\SitePhotoNotFoundException;
use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Url;
use Drupal\delta_qa\AppUrl;
use Drupal\delta_qa\Linking;
use Drupal\delta_qa\Messages;
use Drupal\delta_qa\PendingJudgement;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The connection window, and what the page of the module reads once shown.
 *
 * The page of the module never calls Delta-QA while it loads: its script reads
 * the state of the site (status()), then the latest photo of the home page
 * (photo()), which the server of this site reads from Delta-QA: the access to
 * Delta-QA never reaches the browser.
 */
final class LinkController extends ControllerBase {

  public function __construct(
    private readonly Linking $linking,
    private readonly PendingJudgement $judgement,
    private readonly Messages $messages,
    private readonly ModuleExtensionList $moduleList,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      self::service($container, 'delta_qa.linking', Linking::class),
      self::service($container, 'delta_qa.judgement', PendingJudgement::class),
      self::service($container, 'delta_qa.messages', Messages::class),
      self::service($container, 'extension.list.module', ModuleExtensionList::class),
    );
  }

  /**
   * Connect to Delta-QA: sends the window to Delta-QA.
   */
  public function connect(): Response {
    try {
      $authorization = $this->linking->start((int) $this->currentUser()->id());
      return new TrustedRedirectResponse(AppUrl::campaign()->link($authorization, Campaign::CONNECT));
    }
    catch (\Throwable $failure) {
      $this->messenger()->addError($this->messages->of($failure));
      return new RedirectResponse(Url::fromRoute('delta_qa.settings')->toString());
    }
  }

  /**
   * The window comes back with the answer of Delta-QA: it is read once.
   *
   * The answer is a page of its own, without the theme: in the window, it
   * reloads the page that opened it, which shows what happened, and closes;
   * in a tab, it leaves for the page of the module. The address that carried
   * the code is so left at once.
   */
  public function return(Request $request): Response {
    $query = [];
    foreach (['code', 'state', 'iss', 'error', 'error_description'] as $name) {
      $value = $request->query->get($name);
      if (is_string($value)) {
        $query[$name] = $value;
      }
    }
    try {
      $this->linking->complete((int) $this->currentUser()->id(), $query);
    }
    catch (\Throwable $failure) {
      $this->messenger()->addError($this->messages->of($failure));
    }
    $settings = Url::fromRoute('delta_qa.settings')->toString();
    $script = $request->getBasePath() . '/' . $this->moduleList->getPath('delta_qa') . '/js/delta_qa.return.js';
    $page = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex">'
      . '<title>Delta-QA</title><script src="' . Html::escape($script) . '" defer></script></head>'
      . '<body data-delta-qa-done data-delta-qa-settings="' . Html::escape($settings) . '">'
      . '<p><a href="' . Html::escape($settings) . '">' . Html::escape((string) $this->t('Back to the Delta-QA page')) . '</a></p>'
      . '</body></html>';
    return new Response($page, 200, [
      'Content-Type' => 'text/html; charset=utf-8',
      'Cache-Control' => 'no-store',
      'Referrer-Policy' => 'no-referrer',
    ]);
  }

  /**
   * The state of the site at Delta-QA, for the script of the page.
   */
  public function status(): JsonResponse {
    try {
      $site = $this->linking->readSite();
    }
    catch (\Throwable $failure) {
      return new JsonResponse(['message' => (string) $this->messages->of($failure)], 502);
    }
    $this->judgement->remember($site);
    $answer = ['autoVerify' => $site->autoVerify->toJson()];
    if ($site->lastVerification !== NULL) {
      $pending = $site->lastVerification->pendingPages;
      return new JsonResponse($answer + [
        'state' => 'verified',
        'message' => (string) ($pending === 0
          ? $this->t('Nothing to review. Delta-QA has screenshots of your pages: the next check compares your pages with them.')
          : $this->formatPlural($pending, '1 page changed at the latest check and waits for your review.', '@count pages changed at the latest check and wait for your review.')),
        'link' => AppUrl::campaign()->link($site->lastVerification->url, Campaign::SEE_VERIFICATION),
        'linkLabel' => (string) ($pending === 0 ? $this->t('See the latest check') : $this->t('Review the changes')),
        // The page gives the address of the photo: its CSRF token is written
        // in the HTML of the page, never in this answer.
        'photo' => TRUE,
        'photoLabel' => (string) $this->t('The latest screenshot of your home page'),
      ]);
    }
    if ($site->lastFailedVerification !== NULL) {
      $ticket = $site->lastFailedVerification->ticket;
      return new JsonResponse($answer + [
        'state' => 'failed',
        'message' => (string) ($ticket === NULL
          ? $this->t('The latest check could not finish. Choose "Check now" to run it again.')
          : $this->t('The latest check could not finish. Choose "Check now" to run it again. If it fails again, write to support@delta-qa.com with this reference: @ticket', ['@ticket' => $ticket])),
        'link' => AppUrl::campaign()->link(AppUrl::sites(), Campaign::SEE_FAILED_VERIFICATION),
        'linkLabel' => (string) $this->t('See in Delta-QA'),
      ]);
    }
    return new JsonResponse($answer + [
      'state' => 'verifying',
      'message' => (string) $this->t('Delta-QA is taking screenshots of your pages… It takes a few minutes, and you can leave this page.'),
    ]);
  }

  /**
   * The latest photo of the home page, or the sentence that says why none.
   */
  public function photo(): Response {
    $headers = [
      'X-Content-Type-Options' => 'nosniff',
      'Content-Security-Policy' => "sandbox; default-src 'none'",
      'Cache-Control' => 'private, max-age=60',
    ];
    try {
      $photo = $this->linking->homePhoto();
    }
    catch (SitePhotoNotFoundException) {
      return new Response((string) $this->t('No screenshot of your home page yet.'), 404, $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
    }
    catch (\Throwable $failure) {
      return new Response((string) $this->messages->of($failure), 502, $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
    }
    return new Response($photo->bytes, 200, $headers + ['Content-Type' => $photo->contentType]);
  }

  /**
   * A service of the container, of the class it must be.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container.
   * @param string $id
   *   The service.
   * @param class-string<T> $class
   *   Its class.
   *
   * @return T
   *   The service.
   *
   * @template T of object
   */
  private static function service(ContainerInterface $container, string $id, string $class): object {
    $service = $container->get($id);
    if (!$service instanceof $class) {
      throw new \LogicException('The service ' . $id . ' is not a ' . $class);
    }
    return $service;
  }

}
