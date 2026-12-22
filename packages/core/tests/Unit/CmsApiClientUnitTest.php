<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\CmsApiClient;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\ErrorCode;
use DeltaQa\Cms\Core\Exception\PlanLimitReachedException;
use DeltaQa\Cms\Core\Exception\ServerStartingException;
use DeltaQa\Cms\Core\Exception\SitePhotoNotFoundException;
use DeltaQa\Cms\Core\Exception\SiteVerificationBusyException;
use DeltaQa\Cms\Core\Exception\TokenExpiredException;
use DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Exception\UnknownApiErrorException;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\Cms\Core\Model\PageOrigin;
use DeltaQa\Cms\Core\Model\PageRequest;
use DeltaQa\Cms\Core\Model\SiteDeclarations;
use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\Model\UpdateItem;
use DeltaQa\Cms\Core\Model\UpdateKind;
use DeltaQa\Cms\Core\Tests\Support\FakeTransport;
use DeltaQa\Cms\Core\Token\ApiKey;
use DeltaQa\Cms\Core\Token\TokenSourceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CmsApiClientUnitTest extends TestCase {

  private const KEY = 'dqa_secret-key-never-logged';

  private const API = 'https://app.delta-qa.com/api/cms/v1';

  private FakeTransport $transport;

  private CmsApiClient $client;

  protected function setUp(): void {
    $this->transport = new FakeTransport();
    $this->client = new CmsApiClient(Endpoint::saas(), new ApiKey(self::KEY), $this->transport);
  }

  public function testCreateSiteSendsTheAddressAndTheDeclarationsWithTheBearer(): void {
    $this->transport->answer(201, ['id' => 'site-1']);

    $created = $this->client->createSite('https://gooddeal.example', self::declarations());

    self::assertSame('site-1', $created->id);
    self::assertTrue($created->created);
    $request = $this->transport->last();
    self::assertSame('POST', $request->method);
    self::assertSame(self::API . '/sites', $request->url);
    self::assertSame('Bearer ' . self::KEY, $request->headers['Authorization']);
    self::assertSame('application/json', $request->headers['Content-Type']);
    self::assertSame((string) strlen($request->body ?? ''), $request->headers['Content-Length']);
    self::assertSame([
      'url' => 'https://gooddeal.example',
      'name' => 'GoodDeal',
      'cms' => 'WORDPRESS',
      'cmsVersion' => '6.9',
      'language' => 'fr-FR',
      'timezone' => 'Europe/Paris',
    ], $this->transport->lastJson());
  }

  public function testReadPhotoAnswersTheBytesOfThePageNamedByItsAddress(): void {
    $this->transport->answer(200, "\xFF\xD8\xFF\xE0jpeg", ['Content-Type' => 'image/jpeg']);

    $photo = $this->client->readPhoto('site-1', 'https://gooddeal.example/cart?step=1');

    self::assertSame("\xFF\xD8\xFF\xE0jpeg", $photo->bytes);
    $request = $this->transport->last();
    self::assertSame('GET', $request->method);
    self::assertSame(self::API . '/sites/site-1/photo?url=https%3A%2F%2Fgooddeal.example%2Fcart%3Fstep%3D1', $request->url);
    self::assertSame('Bearer ' . self::KEY, $request->headers['Authorization']);
  }

  public function testReadPhotoOfAPageNoVerificationVisitedIsItsNamedRefusal(): void {
    $this->transport->answer(404, ['code' => 'SITE_PHOTO_NOT_FOUND', 'message' => 'No photo yet.', 'params' => ['url' => 'https://gooddeal.example/'], 'ticket' => 'T-1']);

    $this->expectException(SitePhotoNotFoundException::class);
    $this->client->readPhoto('site-1', 'https://gooddeal.example/');
  }

  public function testReadPhotoRefusesAnAnswerThatIsNoImage(): void {
    $this->transport->answer(200, ['not' => 'an image']);

    $this->expectException(UnexpectedResponseException::class);
    $this->client->readPhoto('site-1', 'https://gooddeal.example/');
  }

  public function testReadPhotoRefusesAnImageThatCouldCarryAScript(): void {
    $this->transport->answer(200, '<svg xmlns="http://www.w3.org/2000/svg"/>', ['Content-Type' => 'image/svg+xml']);

    $this->expectException(UnexpectedResponseException::class);
    $this->client->readPhoto('site-1', 'https://gooddeal.example/');
  }

  public function testCreateSiteOfAnAddressAlreadyHeldAnswersThatSite(): void {
    $this->transport->answer(200, ['id' => 'site-1']);

    self::assertFalse($this->client->createSite('https://gooddeal.example', self::declarations())->created);
  }

  public function testReadSiteReadsItsStateAndItsLastVerification(): void {
    $this->transport->answer(200, [
      'id' => 'site-1',
      'url' => 'https://gooddeal.example',
      'name' => 'GoodDeal',
      'cms' => 'WORDPRESS',
      'cmsVersion' => '6.9',
      'language' => 'fr-FR',
      'timezone' => 'Europe/Paris',
      'autoVerify' => ['core' => TRUE, 'extensions' => FALSE, 'theme' => TRUE],
      'lastVerification' => [
        'id' => 'v-1',
        'completedAt' => '2026-12-18T02:10:00Z',
        'pendingPages' => 2,
        'url' => 'https://app.delta-qa.com/verifications/v-1',
        'launches' => ['WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1', 'WordPress 6.8 → 6.9'],
      ],
      'lastFailedVerification' => ['id' => 'v-2', 'launchedAt' => '2026-12-19T02:10:00Z', 'code' => 'SITE_LOCAL_ACCESS_NOT_ALLOWED'],
      'aFieldAddedLater' => 'ignored',
    ]);

    $site = $this->client->readSite('site-1');

    self::assertSame(self::API . '/sites/site-1', $this->transport->last()->url);
    self::assertSame('GET', $this->transport->last()->method);
    self::assertNull($this->transport->last()->body);
    self::assertSame('GoodDeal', $site->name);
    self::assertFalse($site->autoVerify->extensions);
    self::assertSame(2, $site->pendingPages());
    self::assertNotNull($site->lastVerification);
    self::assertTrue($site->lastVerification->isPending());
    self::assertSame('2026-12-18T02:10:00+00:00', $site->lastVerification->completedAt->format(\DATE_ATOM));
    self::assertSame(['WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1', 'WordPress 6.8 → 6.9'], $site->lastVerification->launches);
    self::assertNotNull($site->lastFailedVerification);
    self::assertSame('SITE_LOCAL_ACCESS_NOT_ALLOWED', $site->lastFailedVerification->code);
    self::assertNull($site->lastFailedVerification->ticket);
  }

  public function testALaunchThatIsNotAStringIsRefusedByName(): void {
    $this->transport->answer(200, [
      'id' => 'site-1', 'url' => 'https://gooddeal.example', 'name' => 'GoodDeal', 'cms' => 'WORDPRESS',
      'cmsVersion' => '6.9', 'language' => 'fr-FR', 'timezone' => 'Europe/Paris',
      'autoVerify' => ['core' => TRUE, 'extensions' => TRUE, 'theme' => TRUE],
      'lastVerification' => [
        'id' => 'v-1', 'completedAt' => '2026-12-18T02:10:00Z', 'pendingPages' => 0,
        'url' => 'https://app.delta-qa.com/verifications/v-1', 'launches' => ['WordPress 6.8 → 6.9', 7],
      ],
    ]);

    $this->expectException(UnexpectedResponseException::class);
    $this->expectExceptionMessage('$.lastVerification.launches[1]');
    $this->client->readSite('site-1');
  }

  public function testASiteBeforeItsFirstVerificationHasNoPendingPage(): void {
    $this->transport->answer(200, [
      'id' => 'site-1', 'url' => 'https://gooddeal.example', 'name' => 'GoodDeal', 'cms' => 'DRUPAL',
      'cmsVersion' => '11.1', 'language' => 'en', 'timezone' => 'UTC',
      'autoVerify' => ['core' => TRUE, 'extensions' => TRUE, 'theme' => TRUE],
    ]);

    $site = $this->client->readSite('site-1');

    self::assertNull($site->lastVerification);
    self::assertNull($site->lastFailedVerification);
    self::assertSame(0, $site->pendingPages());
  }

  public function testASiteIdentifierIsEncodedInTheAddress(): void {
    $this->transport->answer(202, ['id' => 'launch-1']);

    $this->client->verifyNow('a/b c');

    self::assertSame(self::API . '/sites/a%2Fb%20c/verifications', $this->transport->last()->url);
  }

  public function testDeclareSiteSendsTheDeclarationsWithoutTheAddress(): void {
    $this->transport->answer(204);

    $this->client->declareSite('site-1', self::declarations());

    self::assertSame('PUT', $this->transport->last()->method);
    self::assertArrayNotHasKey('url', $this->transport->lastJson());
    self::assertSame('WORDPRESS', $this->transport->lastJson()['cms']);
  }

  public function testPagesAreReadAndSentInTheirOrder(): void {
    $this->transport->answer(200, [
      ['url' => 'https://gooddeal.example/', 'pageType' => 'Basic page', 'origin' => 'EXTENSION', 'addedAt' => '2026-12-18T02:10:00Z'],
      ['url' => 'https://gooddeal.example/cart', 'origin' => 'PERSON', 'addedAt' => '2026-12-18T02:11:00Z'],
    ])->answer(204);

    $pages = $this->client->readPages('site-1');
    $this->client->listPages('site-1', [
      ...array_map(static fn ($page) => $page->toRequest(), $pages),
      new PageRequest('https://gooddeal.example/blog', 'Article', PageOrigin::Extension),
    ]);

    self::assertCount(2, $pages);
    self::assertNull($pages[1]->pageType);
    self::assertSame(self::API . '/sites/site-1/pages', $this->transport->last()->url);
    self::assertSame('PUT', $this->transport->last()->method);
    self::assertSame([
      ['url' => 'https://gooddeal.example/', 'origin' => 'EXTENSION', 'pageType' => 'Basic page'],
      ['url' => 'https://gooddeal.example/cart', 'origin' => 'PERSON'],
      ['url' => 'https://gooddeal.example/blog', 'origin' => 'EXTENSION', 'pageType' => 'Article'],
    ], $this->transport->lastJson());
  }

  public function testAnEmptyListIsSentAsAnEmptyArray(): void {
    $this->transport->answer(204);

    $this->client->listPages('site-1', []);

    self::assertSame('[]', $this->transport->last()->body);
  }

  public function testTheBoxesAreReadAndSetAllThree(): void {
    $this->transport->answer(200, ['core' => TRUE, 'extensions' => FALSE, 'theme' => TRUE])->answer(204);

    $boxes = $this->client->readAutoVerify('site-1');
    $this->client->setAutoVerify('site-1', new AutoVerify(FALSE, FALSE, FALSE));

    self::assertTrue($boxes->launches(UpdateKind::Core));
    self::assertFalse($boxes->launches(UpdateKind::Extension));
    self::assertTrue($boxes->launches(UpdateKind::Theme));
    self::assertSame(self::API . '/sites/site-1/auto-verify', $this->transport->last()->url);
    self::assertSame(['core' => FALSE, 'extensions' => FALSE, 'theme' => FALSE], $this->transport->lastJson());
  }

  public function testAnUpdateWhoseBoxIsTickedLaunchesAVerification(): void {
    $this->transport->answer(202, ['id' => 'launch-1']);

    $launch = $this->client->updateFinished('site-1', new Update(UpdateKind::Extension, TRUE, [
      new UpdateItem('WooCommerce', '9.5', '9.5.1'),
      new UpdateItem('Yoast SEO', '24.0', '24.1'),
    ]));

    self::assertNotNull($launch);
    self::assertSame('launch-1', $launch->id);
    self::assertSame(self::API . '/sites/site-1/updates', $this->transport->last()->url);
    self::assertSame([
      'kind' => 'EXTENSION',
      'automatic' => TRUE,
      'items' => [
        ['name' => 'WooCommerce', 'from' => '9.5', 'to' => '9.5.1'],
        ['name' => 'Yoast SEO', 'from' => '24.0', 'to' => '24.1'],
      ],
    ], $this->transport->lastJson());
  }

  public function testAnUpdateWhoseBoxIsUntickedLaunchesNothing(): void {
    $this->transport->answer(204);

    self::assertNull($this->client->updateFinished('site-1', new Update(UpdateKind::Theme, FALSE, [
      new UpdateItem('Twenty Twenty-Five', '1.0', '1.1'),
    ])));
  }

  public function testVerifyNowPostsWithoutBodyButDeclaresItsLength(): void {
    $this->transport->answer(202, ['id' => 'launch-1']);

    self::assertSame('launch-1', $this->client->verifyNow('site-1')->id);
    $request = $this->transport->last();
    self::assertSame('POST', $request->method);
    self::assertNull($request->body);
    self::assertSame('0', $request->headers['Content-Length']);
    self::assertArrayNotHasKey('Content-Type', $request->headers);
  }

  /**
   * @return iterable<string, array{ErrorCode}>
   */
  public static function errorCodes(): iterable {
    foreach (ErrorCode::cases() as $code) {
      yield $code->value => [$code];
    }
  }

  #[DataProvider('errorCodes')]
  public function testEachErrorCodeRaisesItsOwnException(ErrorCode $code): void {
    $this->transport->answer(409, ['code' => $code->value, 'message' => 'Said in a sentence', 'params' => ['siteId' => 's'], 'ticket' => 'T-1']);

    $raised = $this->raised(fn () => $this->client->verifyNow('site-1'));

    self::assertInstanceOf($code->exceptionClass(), $raised);
    self::assertSame($code->value, $raised->errorCode);
    self::assertSame(409, $raised->status);
    self::assertSame(['siteId' => 's'], $raised->params);
    self::assertSame('T-1', $raised->ticket);
    self::assertSame('Said in a sentence', $raised->serverMessage);
  }

  public function testEachErrorCodeHasItsOwnClass(): void {
    $classes = array_map(static fn (ErrorCode $code): string => $code->exceptionClass(), ErrorCode::cases());

    self::assertCount(count(ErrorCode::cases()), array_unique($classes));
  }

  public function testARefusalNamesWhatItRefusesAndItsTicket(): void {
    $this->transport->answer(402, [
      'code' => 'PLAN_LIMIT_REACHED',
      'message' => 'The offer allows no more site',
      'params' => ['limit' => 'sites', 'current' => 15, 'max' => 15, 'plan' => 'FREE'],
      'ticket' => 'T-42',
    ]);

    $raised = $this->raised(fn () => $this->client->createSite('https://gooddeal.example', self::declarations()));

    self::assertInstanceOf(PlanLimitReachedException::class, $raised);
    self::assertSame(15, $raised->params['max']);
    self::assertSame('Delta-QA answered 402 PLAN_LIMIT_REACHED: The offer allows no more site (ticket T-42)', $raised->getMessage());
  }

  public function testABusyVerificationIsItsOwnException(): void {
    $this->transport->answer(409, ['code' => 'SITE_VERIFICATION_BUSY', 'message' => 'm', 'params' => [], 'ticket' => 't']);

    $this->expectException(SiteVerificationBusyException::class);

    $this->client->updateFinished('site-1', new Update(UpdateKind::Core, FALSE, [new UpdateItem('WordPress', '6.8', '6.9')]));
  }

  public function testATokenRefusedBeforeItsTimeIsReplacedAndTheCallSentAgainOnce(): void {
    $tokens = new class () implements TokenSourceInterface {
      /** @var list<string> */
      public array $refused = [];

      public function accessToken(): string {
        return 'access-' . count($this->refused);
      }

      public function renew(string $refused): bool {
        $this->refused[] = $refused;

        return TRUE;
      }

    };
    $client = new CmsApiClient(Endpoint::saas(), $tokens, $this->transport);
    $refusal = ['code' => 'TOKEN_EXPIRED', 'message' => 'm', 'params' => [], 'ticket' => 't'];

    $this->transport->answer(401, $refusal)->answer(202, ['id' => 'launch-1']);
    self::assertSame('launch-1', $client->verifyNow('site-1')->id);
    self::assertSame(['access-0'], $tokens->refused);
    self::assertSame('Bearer access-1', $this->transport->last()->headers['Authorization']);

    $this->transport->answer(401, $refusal)->answer(401, $refusal);
    self::assertInstanceOf(TokenExpiredException::class, $this->raised(fn () => $client->verifyNow('site-1')));
    self::assertCount(4, $this->transport->requests);
  }

  public function testAStartingServerSaysHowLongToWait(): void {
    $this->transport->answer(503, ['code' => 'SERVER_STARTING', 'message' => 'm', 'params' => [], 'ticket' => 't'], ['Retry-After' => '30']);

    $raised = $this->raised(fn () => $this->client->readSite('site-1'));

    self::assertInstanceOf(ServerStartingException::class, $raised);
    self::assertSame(30, $raised->retryAfter);
  }

  public function testAnErrorCodeAddedLaterIsRaisedUnderItsName(): void {
    $this->transport->answer(400, ['code' => 'SITE_SOMETHING_NEW', 'message' => 'm', 'params' => [], 'ticket' => 't']);

    $raised = $this->raised(fn () => $this->client->readSite('site-1'));

    self::assertInstanceOf(UnknownApiErrorException::class, $raised);
    self::assertSame('SITE_SOMETHING_NEW', $raised->errorCode);
  }

  public function testAnErrorThatIsNotJsonIsUnexpected(): void {
    $this->transport->answer(502, '<html>Bad gateway</html>');

    $raised = $this->raised(fn () => $this->client->readSite('site-1'));

    self::assertInstanceOf(UnexpectedResponseException::class, $raised);
    self::assertSame(502, $raised->status);
  }

  public function testASuccessTheContractDoesNotListIsUnexpected(): void {
    $this->transport->answer(200, ['id' => 'launch-1']);

    $this->expectException(UnexpectedResponseException::class);
    $this->expectExceptionMessage('POST /sites/site-1/verifications answered 200');

    $this->client->verifyNow('site-1');
  }

  public function testAMissingFieldIsUnexpectedAndNamed(): void {
    $this->transport->answer(200, ['id' => 'site-1', 'url' => 'https://gooddeal.example']);

    $this->expectException(UnexpectedResponseException::class);
    $this->expectExceptionMessage('The answer has no field $.name');

    $this->client->readSite('site-1');
  }

  public function testAFieldOfAnotherTypeIsUnexpectedAndNamed(): void {
    $this->transport->answer(200, ['core' => TRUE, 'extensions' => 'yes', 'theme' => TRUE]);

    $this->expectException(UnexpectedResponseException::class);
    $this->expectExceptionMessage('The field $.extensions is not a boolean');

    $this->client->readAutoVerify('site-1');
  }

  public function testAFailureOfTheTransportIsRaisedAsItIs(): void {
    $failure = new TransportException('Connection refused');
    $this->transport->fail($failure);

    self::assertSame($failure, $this->raised(fn () => $this->client->readSite('site-1')));
  }

  public function testNoSecretShowsInAFailureNorInADump(): void {
    $this->transport->answer(401, ['code' => 'INVALID_TOKEN', 'message' => 'm', 'params' => [], 'ticket' => 't']);

    $raised = $this->raised(fn () => $this->client->readSite('site-1'));

    self::assertStringNotContainsString(self::KEY, (string) $raised);
    self::assertStringNotContainsString(self::KEY, print_r($this->transport->last(), TRUE));
    self::assertStringNotContainsString(self::KEY, print_r(new ApiKey(self::KEY), TRUE));
    self::assertSame('[hidden]', HttpRequest::withoutSecrets(['authorization' => 'Bearer x'])['authorization']);
  }

  private static function declarations(): SiteDeclarations {
    return new SiteDeclarations('GoodDeal', Cms::Wordpress, '6.9', 'fr-FR', 'Europe/Paris');
  }

  private function raised(callable $call): \Throwable {
    try {
      $call();
    }
    catch (\Throwable $raised) {
      return $raised;
    }
    self::fail('Nothing was raised');
  }

}
