<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Controller;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Url;
use Drupal\delta_qa\AdminDisplay;
use Drupal\delta_qa\AppUrl;
use Drupal\delta_qa\CmsCore\Campaign;
use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\Exception\SitePhotoNotFoundException;
use Drupal\delta_qa\CmsCore\Extension;
use Drupal\delta_qa\CmsCore\Failure\Failure;
use Drupal\delta_qa\CmsCore\Failure\FailureKind;
use Drupal\delta_qa\CmsCore\Link\CheckStatus;
use Drupal\delta_qa\CmsCore\Model\Photo;
use Drupal\delta_qa\CmsCore\Model\Site;
use Drupal\delta_qa\CmsCore\Model\Verification;
use Drupal\delta_qa\ConnectionWindow;
use Drupal\delta_qa\DeltaQa;
use Drupal\delta_qa\Messages;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The connection window, and what the page of the module reads once shown.
 *
 * The page of the module never calls Delta-QA while it loads: its script reads
 * the state of the site, then the latest photo of the home page. The server of
 * the site asks Delta-QA for both: the access never reaches the browser.
 */
final class LinkController extends ControllerBase {

  /**
   * How long the browser keeps a photo: the one of a check never changes.
   */
  private const PHOTO_KEPT_SECONDS = 604800;

  /**
   * What the return address carries once a page of the site opened it.
   */
  private const AGAIN = 'again';

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly ConnectionWindow $window,
    private readonly Messages $messages,
    private readonly DateFormatterInterface $dates,
    private readonly ModuleExtensionList $moduleList,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      self::service($container, 'delta_qa.extension', DeltaQa::class),
      self::service($container, 'delta_qa.connection_window', ConnectionWindow::class),
      self::service($container, 'delta_qa.messages', Messages::class),
      self::service($container, 'date.formatter', DateFormatterInterface::class),
      self::service($container, 'extension.list.module', ModuleExtensionList::class),
    );
  }

  /**
   * Connect to Delta-QA: sends the window to Delta-QA.
   */
  public function connect(): Response {
    $extension = $this->extension();
    try {
      $authorization = $this->window->open($extension->linking);
    }
    catch (\Throwable $failure) {
      $this->messenger()->addError($this->messages->of($failure));
      return $this->closeTheWindow();
    }
    return new TrustedRedirectResponse(AppUrl::link($authorization, Campaign::CONNECT));
  }

  /**
   * The window comes back with the answer of Delta-QA: it is read once.
   *
   * With cookie_samesite: Strict, a browser that comes from another site does
   * not send the session of the person. It does when a page of this site opens
   * the address: the first answer is such a page.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   When the person does not administer the site.
   */
  public function return(Request $request): Response {
    if (!$this->currentUser()->hasPermission(AdminDisplay::PERMISSION)) {
      if ($request->query->has(self::AGAIN)) {
        throw new AccessDeniedHttpException('Only a person who administers this site connects it to Delta-QA');
      }
      return $this->openAgain($request);
    }
    $extension = $this->extension();
    try {
      $notChecked = $this->window->comeBack($extension->linking, $request->query->all());
      if ($notChecked !== NULL) {
        $this->messenger()->addWarning(Messages::said(
          $this->t('This site is connected, but its first check could not start.'),
          $this->messages->reason(Failure::of($notChecked)),
        ));
      }
    }
    catch (\Throwable $failure) {
      $this->messenger()->addError($this->messages->of($failure));
    }
    return $this->closeTheWindow();
  }

  /**
   * The state of the site at Delta-QA, for the script of the page.
   *
   * A failure is an answer too: the script shows its sentence.
   */
  public function status(): JsonResponse {
    $extension = $this->extension();
    try {
      $site = $extension->link->readSite();
    }
    catch (DeltaQaException $failure) {
      $kind = $failure->kind();
      return new JsonResponse([
        'message' => Messages::plain($this->messages->of($failure)),
        // The page says why the site is no longer linked, once loaded again.
        'unlinked' => $kind === FailureKind::Unlinked,
        // Another connection gives back an access Delta-QA refuses.
        'connects' => $kind === FailureKind::AccessRefused,
        'linkLabel' => (string) $this->t('Connect to Delta-QA'),
      ]);
    }
    return new JsonResponse($this->read($site, $extension->link->statusOf($site)));
  }

  /**
   * The latest photo of the home page, or the sentence that says why none.
   */
  public function photo(): Response {
    try {
      $photo = $this->extension()->link->homePhoto();
    }
    catch (SitePhotoNotFoundException) {
      return self::noPhoto(Response::HTTP_NOT_FOUND, $this->t('No screenshot of your home page yet.'));
    }
    catch (DeltaQaException $failure) {
      return self::noPhoto(Response::HTTP_BAD_GATEWAY, $this->messages->of($failure));
    }
    // The photo of a check has its own address: the script writes the check in
    // it.
    return self::raw($photo->bytes, Response::HTTP_OK, Photo::TYPE, 'private, max-age=' . self::PHOTO_KEPT_SECONDS);
  }

  /**
   * What the page says of the site just read.
   *
   * @return array<string, mixed>
   *   For the script of the page.
   */
  private function read(Site $site, CheckStatus $status): array {
    $last = $site->lastVerification;
    $failed = $site->lastFailedVerification;
    $answer = ['state' => $status->value, 'autoVerify' => $site->autoVerify->toJson()];
    if ($last !== NULL) {
      $answer['check'] = $last->id;
      $answer['photoLabel'] = (string) $this->t('The latest screenshot of your home page');
    }
    return $answer + match (TRUE) {
      $status === CheckStatus::UnderWay => [
        'message' => (string) $this->t('Delta-QA is taking screenshots of your pages… It takes a few minutes, and you can leave this page.'),
      ],
      $status === CheckStatus::Failed && $failed !== NULL => [
        'message' => Messages::plain($this->messages->failedCheck($failed->code, $failed->ticket)),
        'link' => AppUrl::link(AppUrl::sites(), Campaign::SEE_FAILED_VERIFICATION),
        'linkLabel' => (string) $this->t('See in Delta-QA'),
      ],
      $last !== NULL => $this->finished($last),
      default => [
        'message' => (string) $this->t('This site has not been checked yet. Choose "Check now" to take its first screenshots.'),
      ],
    };
  }

  /**
   * What the page says of a check that is over.
   *
   * @return array{message: string, link: string, linkLabel: string}
   *   For the script of the page.
   */
  private function finished(Verification $last): array {
    $changed = $last->pendingPages;
    return [
      'message' => Messages::plain(Messages::said(
        $changed === 0
          ? $this->t('Nothing to review. The next check compares your pages again.')
          : $this->formatPlural($changed, '1 page changed at the latest check and waits for your review.', '@count pages changed at the latest check and wait for your review.'),
        $this->t('Latest check: @date.', ['@date' => $this->dates->format($last->completedAt->getTimestamp())]),
      )),
      'link' => AppUrl::link($last->url, Campaign::SEE_VERIFICATION),
      'linkLabel' => (string) ($changed === 0 ? $this->t('See the latest check') : $this->t('Review the changes')),
    ];
  }

  /**
   * The window has done its part: it shows the page of the module.
   *
   * A page of its own, without the theme: in the window, its script loads the
   * page that opened it again, which says what happened, and closes; in a tab,
   * it leaves for the page of the module. The address that carried the code is
   * so left at once.
   */
  private function closeTheWindow(): Response {
    $settings = self::address(Url::fromRoute('delta_qa.settings'));
    $script = self::address(Url::fromUri('base:' . $this->moduleList->getPath('delta_qa') . '/js/delta_qa.return.js'));
    return $this->pageOfTheWindow(
      '<script src="' . $script . '" defer></script>',
      '<body data-delta-qa-done data-delta-qa-settings="' . $settings . '">',
      $settings,
    );
  }

  /**
   * The window opens the return address again, from this page of the site.
   */
  private function openAgain(Request $request): Response {
    $again = self::address(Url::fromRoute('delta_qa.return', [], ['query' => [self::AGAIN => 1] + $request->query->all()]));
    return $this->pageOfTheWindow('<meta http-equiv="refresh" content="0;url=' . $again . '">', '<body>', $again);
  }

  /**
   * An address, as the HTML of a page writes it.
   */
  private static function address(Url $url): string {
    return Html::escape($url->toString(TRUE)->getGeneratedUrl());
  }

  /**
   * A page the window only goes through.
   *
   * @param string $leaves
   *   What makes the window leave it: an element of its head.
   * @param string $body
   *   The start of its body.
   * @param string $address
   *   Where its link goes, for a browser that does not leave.
   */
  private function pageOfTheWindow(string $leaves, string $body, string $address): Response {
    $back = Html::escape((string) $this->t('Back to the Delta-QA page'));
    $page = <<<HTML
      <!DOCTYPE html>
      <html>
      <head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Delta-QA</title>$leaves</head>
      $body<p><a href="$address">$back</a></p></body>
      </html>
      HTML;
    return new Response($page, Response::HTTP_OK, [
      'Content-Type' => 'text/html; charset=utf-8',
      'Cache-Control' => 'no-store',
      'Referrer-Policy' => 'no-referrer',
    ]);
  }

  /**
   * What the module does at Delta-QA.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   Where the module cannot work: its page says why, and links to none of
   *   these addresses.
   */
  private function extension(): Extension {
    return $this->deltaQa->extension() ?? throw new NotFoundHttpException('The module cannot work on this site: its page says why');
  }

  /**
   * Why there is no photo, as a text.
   */
  private static function noPhoto(int $status, MarkupInterface $why): Response {
    return self::raw(Messages::plain($why), $status, 'text/plain; charset=utf-8', 'no-store');
  }

  /**
   * An answer the browser shows as what it is, and never runs.
   */
  private static function raw(string $body, int $status, string $type, string $cache): Response {
    return new Response($body, $status, [
      'Content-Type' => $type,
      'Cache-Control' => $cache,
      'Content-Security-Policy' => "sandbox; default-src 'none'",
    ]);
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
