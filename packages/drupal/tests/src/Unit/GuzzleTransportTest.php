<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Unit;

use Drupal\delta_qa\CmsCore\Exception\TransportException;
use Drupal\delta_qa\CmsCore\Http\HttpRequest;
use Drupal\delta_qa\Http\GuzzleTransport;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\RequestInterface;

/**
 * The transport of the core through the HTTP client of Drupal.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
final class GuzzleTransportTest extends UnitTestCase {

  /**
   * The requests the client received.
   *
   * @var list<array{request: \Psr\Http\Message\RequestInterface, options: array<array-key, mixed>}>
   */
  private array $sent = [];

  /**
   * A client that answers what it was given.
   */
  private function client(MockHandler $answers): Client {
    $stack = HandlerStack::create($answers);
    $stack->push(fn (callable $handler): callable => function (RequestInterface $request, array $options) use ($handler) {
      $this->sent[] = ['request' => $request, 'options' => $options];
      return $handler($request, $options);
    });
    return new Client(['handler' => $stack]);
  }

  /**
   * The headers and the body leave as they are, the answer comes back whole.
   */
  public function testSendsTheRequestAsItIs(): void {
    $transport = new GuzzleTransport($this->client(new MockHandler([
      new Response(201, ['Content-Type' => 'application/json', 'X-Twice' => ['a', 'b']], '{"id":"s-1"}'),
    ])));

    $response = $transport->send(new HttpRequest('POST', 'https://app.delta-qa.test/api/cms/v1/sites', [
      'Authorization' => 'Bearer secret-token',
      'Content-Type' => 'application/json',
    ], '{"url":"https://gooddeal.example/"}'));

    self::assertSame(201, $response->status);
    self::assertSame('{"id":"s-1"}', $response->body);
    self::assertSame('a, b', $response->header('x-twice'));
    $request = $this->sent[0]['request'];
    self::assertInstanceOf(Request::class, $request);
    self::assertSame('POST', $request->getMethod());
    self::assertSame('Bearer secret-token', $request->getHeaderLine('Authorization'));
    self::assertSame((string) strlen('{"url":"https://gooddeal.example/"}'), $request->getHeaderLine('Content-Length'));
    self::assertSame('{"url":"https://gooddeal.example/"}', (string) $request->getBody());
    $options = $this->sent[0]['options'];
    self::assertFalse($options['allow_redirects']);
    self::assertFalse($options['http_errors']);
  }

  /**
   * A refusal is an answer: the core reads its code.
   */
  public function testAnswersEveryStatus(): void {
    $transport = new GuzzleTransport($this->client(new MockHandler([
      new Response(409, ['Content-Type' => 'application/json'], '{"code":"SITE_VERIFICATION_BUSY"}'),
      new Response(302, ['Location' => 'https://elsewhere.example/']),
    ])));

    self::assertSame(409, $transport->send(new HttpRequest('POST', 'https://app.delta-qa.test/x', [], ''))->status);
    self::assertSame(302, $transport->send(new HttpRequest('GET', 'https://app.delta-qa.test/y', []))->status);
  }

  /**
   * No answer at all is the one failure the transport raises, its cause kept.
   */
  public function testNoAnswerRaises(): void {
    $refused = new ConnectException('cURL error 7: Failed to connect', new Request('GET', 'https://app.delta-qa.test/'));
    $transport = new GuzzleTransport($this->client(new MockHandler([$refused])));

    try {
      $transport->send(new HttpRequest('GET', 'https://app.delta-qa.test/api/cms/v1/sites/s-1', ['Authorization' => 'Bearer secret-token']));
      self::fail('No answer must raise');
    }
    catch (TransportException $failure) {
      self::assertSame($refused, $failure->getPrevious());
      self::assertStringContainsString('GET https://app.delta-qa.test/api/cms/v1/sites/s-1', $failure->getMessage());
      self::assertStringNotContainsString('secret-token', $failure->getMessage());
    }
  }

}
