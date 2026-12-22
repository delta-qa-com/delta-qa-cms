<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Contract;

use DeltaQa\Cms\Core\CmsApiClient;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\Cms\Core\Model\PageOrigin;
use DeltaQa\Cms\Core\Model\PageRequest;
use DeltaQa\Cms\Core\Model\SiteDeclarations;
use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\Model\UpdateItem;
use DeltaQa\Cms\Core\Model\UpdateKind;
use DeltaQa\Cms\Core\Tests\Support\CurlTransport;
use DeltaQa\Cms\Core\Token\ApiKey;
use PHPUnit\Framework\TestCase;

/**
 * Every operation of the client against a mock of the contract that validates each request
 * (`prism mock --errors contract/openapi/v1.yaml`): a request the contract refuses fails the test, and so does
 * an answer the client cannot read.
 */
final class CmsApiContractTest extends TestCase {

  private CmsApiClient $client;

  private string $mock;

  protected function setUp(): void {
    $mock = getenv('DELTAQA_CMS_MOCK_URL');
    if (!is_string($mock) || $mock === '') {
      self::fail('DELTAQA_CMS_MOCK_URL names no mock of the contract: start one as the README says');
    }
    $this->mock = rtrim($mock, '/');
    $this->client = new CmsApiClient(new Endpoint($this->mock, $this->mock . '/unused'), new ApiKey('dqa_contract'), new CurlTransport());
  }

  public function testTheMockRefusesARequestTheContractRefuses(): void {
    $response = (new CurlTransport())->send(new HttpRequest('POST', $this->mock . '/sites', [
      'Authorization' => 'Bearer dqa_contract',
      'Content-Type' => 'application/json',
    ], '{"url":"https://gooddeal.example"}'));

    self::assertSame(422, $response->status, 'The mock does not validate requests: start it with --errors');
  }

  public function testCreateSite(): void {
    self::assertNotSame('', $this->client->createSite('https://gooddeal.example', self::declarations())->id);
  }

  public function testReadSite(): void {
    self::assertNotSame('', $this->client->readSite('site-1')->id);
  }

  public function testDeclareSite(): void {
    $this->client->declareSite('site-1', self::declarations());
    $this->addToAssertionCount(1);
  }

  public function testReadPages(): void {
    foreach ($this->client->readPages('site-1') as $page) {
      self::assertNotSame('', $page->url);
    }
    $this->addToAssertionCount(1);
  }

  public function testListPages(): void {
    $this->client->listPages('site-1', [
      new PageRequest('https://gooddeal.example/', 'Basic page', PageOrigin::Extension),
      new PageRequest('https://gooddeal.example/cart', NULL, PageOrigin::Person),
    ]);
    $this->addToAssertionCount(1);
  }

  public function testReadAutoVerify(): void {
    $this->client->readAutoVerify('site-1');
    $this->addToAssertionCount(1);
  }

  public function testSetAutoVerify(): void {
    $this->client->setAutoVerify('site-1', new AutoVerify(TRUE, FALSE, TRUE));
    $this->addToAssertionCount(1);
  }

  public function testUpdateFinished(): void {
    $this->client->updateFinished('site-1', new Update(UpdateKind::Extension, TRUE, [
      new UpdateItem('WooCommerce', '9.5', '9.5.1'),
    ]));
    $this->addToAssertionCount(1);
  }

  public function testReadPhoto(): void {
    self::assertNotSame('', $this->client->readPhoto('site-1', 'https://gooddeal.example/')->bytes);
  }

  public function testVerifyNow(): void {
    self::assertNotSame('', $this->client->verifyNow('site-1')->id);
  }

  private static function declarations(): SiteDeclarations {
    return new SiteDeclarations('GoodDeal', Cms::Wordpress, '6.9', 'fr-FR', 'Europe/Paris');
  }

}
