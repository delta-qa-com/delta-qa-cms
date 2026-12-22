<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\AuthorizationResponseException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\Cms\Core\OAuth\PendingAuthorization;
use DeltaQa\Cms\Core\Tests\Support\FakeTransport;
use DeltaQa\Cms\Core\Tests\Support\FixedClock;
use PHPUnit\Framework\TestCase;

final class OAuthClientUnitTest extends TestCase {

  private const APP = 'https://app.delta-qa.com';

  private const RETURN = 'https://gooddeal.example/wp-admin/admin.php?page=delta-qa';

  private FakeTransport $transport;

  private FixedClock $clock;

  private OAuthClient $client;

  protected function setUp(): void {
    $this->transport = new FakeTransport();
    $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-18T10:00:00Z'));
    $this->client = new OAuthClient(Endpoint::saas(), $this->transport, $this->clock);
  }

  public function testTheServerIsReadFromItsDescriptionOnce(): void {
    $this->describe();

    $this->client->server();
    $server = $this->client->server();

    self::assertCount(1, $this->transport->requests);
    self::assertSame(self::APP . '/.well-known/oauth-authorization-server', $this->transport->last()->url);
    self::assertSame(self::APP . '/api/oauth/token', $server->tokenEndpoint);
    self::assertTrue($server->returnsIssuer);
  }

  public function testAServerWithoutPkceS256IsRefused(): void {
    $this->transport->answer(200, [
      'issuer' => self::APP,
      'authorization_endpoint' => self::APP . '/a',
      'token_endpoint' => self::APP . '/t',
      'registration_endpoint' => self::APP . '/r',
      'code_challenge_methods_supported' => ['plain'],
    ]);

    $this->expectException(UnexpectedResponseException::class);
    $this->expectExceptionMessage('PKCE S256');

    $this->client->server();
  }

  public function testTheSiteRegistersAsAPublicClient(): void {
    $this->describe()->answer(201, ['client_id' => 'client-1']);

    self::assertSame('client-1', $this->client->register('GoodDeal', self::RETURN));
    self::assertSame(self::APP . '/api/oauth/register', $this->transport->last()->url);
    self::assertSame([
      'client_name' => 'GoodDeal',
      'redirect_uris' => [self::RETURN],
      'grant_types' => ['authorization_code', 'refresh_token'],
      'response_types' => ['code'],
      'token_endpoint_auth_method' => 'none',
    ], $this->transport->lastJson());
  }

  public function testASiteWithALongNameRegistersAllTheSame(): void {
    $this->describe()->answer(201, ['client_id' => 'client-1']);

    $this->client->register(str_repeat('é', OAuthClient::MAX_CLIENT_NAME + 1), self::RETURN);

    self::assertSame(str_repeat('é', OAuthClient::MAX_CLIENT_NAME - 1) . '…', $this->transport->lastJson()['client_name']);
  }

  public function testARefusedRegistrationSaysWhy(): void {
    $this->describe()->answer(400, ['error' => 'invalid_redirect_uri', 'error_description' => 'Refused']);

    try {
      $this->client->register('GoodDeal', 'http://localhost/back');
      self::fail('The registration was not refused');
    }
    catch (OAuthErrorException $e) {
      self::assertSame('invalid_redirect_uri', $e->error);
      self::assertSame('Refused', $e->description);
    }
  }

  public function testAnAuthorizationAsksACodeWithPkceS256ForTheCmsApi(): void {
    $this->describe();

    $pending = $this->client->startAuthorization('client-1', self::RETURN);

    self::assertStringStartsWith(self::APP . '/api/oauth/authorize?', $pending->authorizationUrl);
    parse_str((string) parse_url($pending->authorizationUrl, PHP_URL_QUERY), $query);
    self::assertSame('code', $query['response_type']);
    self::assertSame('client-1', $query['client_id']);
    self::assertSame(self::RETURN, $query['redirect_uri']);
    self::assertSame('S256', $query['code_challenge_method']);
    self::assertSame(self::APP . '/api/cms/v1', $query['resource']);
    self::assertSame($pending->state, $query['state']);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $pending->codeVerifier, TRUE)), '+/', '-_'), '=');
    self::assertSame($challenge, $query['code_challenge']);
    self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $pending->codeVerifier);
    self::assertStringNotContainsString($pending->codeVerifier, $pending->authorizationUrl);
  }

  public function testEachAuthorizationHasItsOwnStateAndVerifier(): void {
    $this->describe();

    $first = $this->client->startAuthorization('client-1', self::RETURN);
    $second = $this->client->startAuthorization('client-1', self::RETURN);

    self::assertNotSame($first->state, $second->state);
    self::assertNotSame($first->codeVerifier, $second->codeVerifier);
  }

  public function testTheReturnIsExchangedForAConnection(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);
    $this->transport->answer(200, ['access_token' => 'access-1', 'token_type' => 'Bearer', 'expires_in' => 3600, 'refresh_token' => 'refresh-1']);

    $connection = $this->client->completeAuthorization($pending, ['code' => 'code-1', 'state' => $pending->state, 'iss' => self::APP]);

    self::assertSame('client-1', $connection->clientId);
    self::assertSame('access-1', $connection->accessToken);
    self::assertSame('refresh-1', $connection->refreshToken);
    self::assertSame('2026-12-18T11:00:00+00:00', $connection->expiresAt->format(\DATE_ATOM));
    $request = $this->transport->last();
    self::assertSame(self::APP . '/api/oauth/token', $request->url);
    self::assertSame('application/x-www-form-urlencoded', $request->headers['Content-Type']);
    self::assertArrayNotHasKey('Authorization', $request->headers);
    self::assertSame([
      'grant_type' => 'authorization_code',
      'code' => 'code-1',
      'redirect_uri' => self::RETURN,
      'client_id' => 'client-1',
      'code_verifier' => $pending->codeVerifier,
      'resource' => self::APP . '/api/cms/v1',
    ], $this->transport->lastForm());
  }

  public function testAPersonWhoRefusesIsAnOAuthError(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);

    $this->expectException(OAuthErrorException::class);
    $this->expectExceptionMessage('access_denied');

    $this->client->completeAuthorization($pending, ['error' => 'access_denied', 'state' => $pending->state]);
  }

  public function testAReturnOfAnotherAuthorizationIsRefused(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);

    $this->expectException(AuthorizationResponseException::class);
    $this->expectExceptionMessage('another state');

    $this->client->completeAuthorization($pending, ['code' => 'code-1', 'state' => 'forged', 'iss' => self::APP]);
  }

  public function testARefusalOfAnotherAuthorizationIsNotTakenForAnAnswer(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);

    $this->expectException(AuthorizationResponseException::class);
    $this->expectExceptionMessage('another state');

    $this->client->completeAuthorization($pending, ['error' => 'access_denied', 'state' => 'forged']);
  }

  public function testAnEndpointThatIsNoWebAddressIsRefused(): void {
    $this->transport->answer(200, [
      'issuer' => self::APP,
      'authorization_endpoint' => 'javascript:alert(1)',
      'token_endpoint' => self::APP . '/t',
      'registration_endpoint' => self::APP . '/r',
      'code_challenge_methods_supported' => ['S256'],
    ]);

    $this->expectException(UnexpectedResponseException::class);
    $this->expectExceptionMessage('authorization_endpoint');

    $this->client->server();
  }

  public function testNoSecretShowsInADumpOfARequestOrOfAnAnswer(): void {
    $this->describe()->answer(200, ['access_token' => 'access-2', 'token_type' => 'Bearer', 'expires_in' => 60, 'refresh_token' => 'refresh-2']);

    $this->client->refresh(self::connection());

    self::assertStringNotContainsString('refresh-1', print_r($this->transport->last(), TRUE));
    self::assertStringNotContainsString('refresh-2', print_r(new HttpResponse(200, [], '{"refresh_token":"refresh-2"}'), TRUE));
  }

  public function testAReturnFromAnotherIssuerIsRefused(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);

    $this->expectException(AuthorizationResponseException::class);
    $this->expectExceptionMessage('issuer');

    $this->client->completeAuthorization($pending, ['code' => 'code-1', 'state' => $pending->state, 'iss' => 'https://evil.example']);
  }

  public function testAReturnWithoutCodeIsRefused(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);

    $this->expectException(AuthorizationResponseException::class);
    $this->expectExceptionMessage('no code');

    $this->client->completeAuthorization($pending, ['state' => $pending->state, 'iss' => self::APP]);
  }

  public function testARefusedCodeIsAnOAuthError(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);
    $this->transport->answer(400, ['error' => 'invalid_grant']);

    $this->expectException(OAuthErrorException::class);
    $this->expectExceptionMessage('invalid_grant');

    $this->client->completeAuthorization($pending, ['code' => 'code-1', 'state' => $pending->state, 'iss' => self::APP]);
  }

  public function testATokenThatIsNotBearerIsUnexpected(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);
    $this->transport->answer(200, ['access_token' => 'a', 'token_type' => 'DPoP', 'expires_in' => 3600, 'refresh_token' => 'r']);

    $this->expectException(UnexpectedResponseException::class);

    $this->client->completeAuthorization($pending, ['code' => 'code-1', 'state' => $pending->state, 'iss' => self::APP]);
  }

  public function testAConnectionIsRenewedByItsRefreshToken(): void {
    $this->describe()->answer(200, ['access_token' => 'access-2', 'token_type' => 'bearer', 'expires_in' => 60, 'refresh_token' => 'refresh-2']);

    $renewed = $this->client->refresh(self::connection());

    self::assertSame('access-2', $renewed->accessToken);
    self::assertSame('refresh-2', $renewed->refreshToken);
    self::assertSame([
      'grant_type' => 'refresh_token',
      'refresh_token' => 'refresh-1',
      'client_id' => 'client-1',
      'resource' => self::APP . '/api/cms/v1',
    ], $this->transport->lastForm());
  }

  public function testAConnectionIsWithdrawnByItsRefreshToken(): void {
    $this->describe()->answer(200);

    $this->client->revoke(self::connection());

    self::assertSame(self::APP . '/api/oauth/revoke', $this->transport->last()->url);
    self::assertSame(['token' => 'refresh-1', 'token_type_hint' => 'refresh_token', 'client_id' => 'client-1'], $this->transport->lastForm());
  }

  public function testWhatTheCmsStoresComesBackTheSameAndHidesItsSecrets(): void {
    $this->describe();
    $pending = $this->client->startAuthorization('client-1', self::RETURN);
    $connection = self::connection();

    $pendingBack = PendingAuthorization::fromArray($pending->toArray());
    $connectionBack = Connection::fromArray($connection->toArray());

    self::assertEquals($pending, $pendingBack);
    self::assertSame($connection->toArray(), $connectionBack->toArray());
    self::assertStringNotContainsString($pending->codeVerifier, print_r($pending, TRUE));
    self::assertStringNotContainsString('access-1', print_r($connection, TRUE));
    self::assertStringNotContainsString('refresh-1', print_r($connection, TRUE));
  }

  public function testAStoredConnectionMissingAValueIsRefusedWithoutItsValues(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The stored value refreshToken is missing');

    Connection::fromArray(['clientId' => 'c', 'accessToken' => 'secret', 'expiresAt' => 1]);
  }

  private function describe(): FakeTransport {
    return $this->transport->answer(200, [
      'issuer' => self::APP,
      'authorization_endpoint' => self::APP . '/api/oauth/authorize',
      'token_endpoint' => self::APP . '/api/oauth/token',
      'registration_endpoint' => self::APP . '/api/oauth/register',
      'revocation_endpoint' => self::APP . '/api/oauth/revoke',
      'code_challenge_methods_supported' => ['S256'],
      'authorization_response_iss_parameter_supported' => TRUE,
    ]);
  }

  private static function connection(): Connection {
    return new Connection('client-1', 'access-1', 'refresh-1', new \DateTimeImmutable('2026-12-18T10:30:00Z'));
  }

}
