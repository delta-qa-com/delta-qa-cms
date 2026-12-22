<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

/**
 * Delta-QA in memory, as its contract and its authorization server behave.
 *
 * What an extension asks changes its state. What a check, or a person, does
 * there is said by the test.
 *
 * It names no class of the core: the tests of the extensions, which ship the
 * core under another name, use it too.
 *
 * @phpstan-type Answer array{status: int, headers: array<string, string>, body: string}
 * @phpstan-type Check array{id: string, completedAt: string, pendingPages: int, url: string, launches: list<string>}
 */
final class DeltaQaInMemory {

  /**
   * The address of the screens of the service.
   */
  public const APP = 'https://app.delta-qa.com';

  /**
   * The address of its API.
   */
  private const API = self::APP . '/api/cms/v1';

  /**
   * How long an access token opens the API.
   */
  private const TOKEN_SECONDS = 900;

  /**
   * How long a connection nothing uses stays open here: sixty days.
   */
  private const UNUSED_SECONDS = 5184000;

  /**
   * The boxes of a site that has just been created.
   */
  private const HOLDS = ['core' => TRUE, 'extensions' => TRUE, 'theme' => TRUE];

  /**
   * The calls received: "POST /sites", "POST updates", "token"...
   *
   * @var list<string>
   */
  public array $calls = [];

  /**
   * The updates received, as they were sent.
   *
   * @var list<array<array-key, mixed>>
   */
  public array $updates = [];

  /**
   * What the site declared last.
   *
   * @var array<string, mixed>
   */
  public array $declared = [];

  /**
   * The addresses of the pages of the site, in order.
   *
   * @var list<string>
   */
  public array $pages = [];

  /**
   * The boxes of the site.
   *
   * @var array{core: bool, extensions: bool, theme: bool}
   */
  public array $boxes = self::HOLDS;

  /**
   * The site it holds. NULL when it holds none.
   */
  public ?string $siteId = NULL;

  /**
   * The workspace the person who agrees in the window connects the site to.
   */
  public string $workspace = 'GoodDeal';

  /**
   * The address of the site, as it was created.
   *
   * @var string
   */
  private string $url = '';

  /**
   * The workspace that holds the site.
   *
   * @var string
   */
  private string $holder = '';

  /**
   * The connections it knows, by refresh token.
   *
   * @var array<string, array{client: string, workspace: string, access: string, expiresAt: int}>
   */
  public array $grants = [];

  /**
   * How many checks were launched, each once whatever joined it.
   *
   * @var int
   */
  public int $checks = 0;

  /**
   * Whether a check waits for its turn, and takes what is told meanwhile.
   *
   * Delta-QA starts it at once.
   */
  public bool $checksWait = FALSE;

  /**
   * Where the check under way stands. NULL when there is none.
   *
   * @var 'queued'|'running'|null
   */
  private ?string $check = NULL;

  /**
   * Whether a person suspended or archived the site.
   */
  private bool $suspended = FALSE;

  /**
   * What launched the check under way.
   *
   * @var list<string>
   */
  private array $launches = [];

  /**
   * The last check that finished.
   *
   * @var Check|null
   */
  private ?array $last = NULL;

  /**
   * The latest check, when it could not finish.
   *
   * @var array{id: string, launchedAt: string, code?: string, ticket?: string}|null
   */
  private ?array $failed = NULL;

  /**
   * The calls it refuses. NULL for a call that never arrives.
   *
   * @var array<string, array{status: int, code: string, headers: array<string, string>, params: array<string, mixed>}|null>
   */
  private array $refusals = [];

  /**
   * How many of these calls still arrive before they are cut.
   *
   * @var array<string, int>
   */
  private array $passing = [];

  /**
   * The calls whose next answer never arrives.
   *
   * @var list<string>
   */
  private array $unanswered = [];

  /**
   * What makes each identifier unique.
   */
  private int $serial = 0;

  /**
   * Constructs a new DeltaQaInMemory object.
   *
   * @param \Closure(): \DateTimeImmutable $now
   *   Gives the present moment.
   */
  public function __construct(private readonly \Closure $now) {
  }

  /**
   * Refuses a call, until accept().
   *
   * @param string $call
   *   The call, named as in $calls.
   * @param int $status
   *   The HTTP status of the refusal.
   * @param string $code
   *   Its error code.
   * @param int|null $retryAfter
   *   The seconds it asks to wait. NULL when it asks nothing.
   * @param array<string, mixed> $params
   *   What the refusal names.
   */
  public function refuse(string $call, int $status, string $code, ?int $retryAfter = NULL, array $params = []): void {
    $this->refusals[$call] = [
      'status' => $status,
      'code' => $code,
      'headers' => $retryAfter === NULL ? [] : ['Retry-After' => (string) $retryAfter],
      'params' => $params,
    ];
  }

  /**
   * Puts Delta-QA out of reach of a call, until accept().
   *
   * @param string $call
   *   The call, named as in $calls.
   * @param int $passing
   *   How many of them still arrive before.
   */
  public function cut(string $call, int $passing = 0): void {
    $this->refusals[$call] = NULL;
    $this->passing[$call] = $passing;
  }

  /**
   * Answers a call again.
   */
  public function accept(string $call): void {
    unset($this->refusals[$call], $this->passing[$call]);
  }

  /**
   * Loses the next answer to a call, once it is done what it asks.
   */
  public function losesTheAnswerTo(string $call): void {
    $this->unanswered[] = $call;
  }

  /**
   * The check that waited visits the pages: it takes no other update.
   */
  public function checkRuns(): void {
    $this->check = 'running';
  }

  /**
   * The check under way finishes.
   *
   * @param int $pendingPages
   *   The pages that changed.
   * @param list<string>|null $launches
   *   What launched it, when it is not what was told.
   */
  public function checkFinishes(int $pendingPages = 0, ?array $launches = NULL): void {
    $id = 'comparison-' . ++$this->serial;
    $this->last = [
      'id' => $id,
      'completedAt' => ($this->now)()->format(\DATE_ATOM),
      'pendingPages' => $pendingPages,
      'url' => self::APP . '/comparisons/' . $id,
      'launches' => $launches ?? $this->launches,
    ];
    $this->failed = NULL;
    $this->check = NULL;
    $this->launches = [];
  }

  /**
   * The check under way cannot finish.
   */
  public function checkFails(?string $code): void {
    $this->failed = ['id' => 'check-' . ++$this->serial, 'launchedAt' => ($this->now)()->format(\DATE_ATOM)]
      + ($code === NULL ? [] : ['code' => $code, 'ticket' => 'T-' . $this->serial]);
    $this->check = NULL;
    $this->launches = [];
  }

  /**
   * A person judges every page of the last check.
   */
  public function everyPageIsJudged(): void {
    if ($this->last !== NULL) {
      $this->last['pendingPages'] = 0;
    }
  }

  /**
   * A person launches a check from the screens of Delta-QA.
   */
  public function checkIsLaunchedThere(): void {
    $this->launch(NULL);
  }

  /**
   * A person suspends the site, or archives it.
   *
   * Delta-QA checks it no more, and the state of the site does not say so.
   */
  public function suspends(): void {
    $this->suspended = TRUE;
  }

  /**
   * Whether a check is under way.
   */
  public function isChecking(): bool {
    return $this->check !== NULL;
  }

  /**
   * The workspace of the person already holds the site.
   *
   * Another installation of the extension connected it.
   *
   * @param string $url
   *   The address of the site.
   * @param list<string> $pages
   *   The addresses of its pages.
   */
  public function knows(string $url, array $pages): void {
    $this->siteId = 'site-' . ++$this->serial;
    $this->url = $url;
    $this->holder = $this->workspace;
    $this->pages = $pages;
  }

  /**
   * A person removes the site.
   */
  public function removeSite(): void {
    $this->siteId = NULL;
  }

  /**
   * A person removes every page of the site.
   */
  public function removePages(): void {
    $this->pages = [];
  }

  /**
   * A person withdraws every access.
   */
  public function withdrawAccess(): void {
    $this->grants = [];
  }

  /**
   * The person signs in, in the window, and agrees.
   *
   * @param string $authorizationUrl
   *   The address the window was opened at.
   *
   * @return array{state: string, code: string, iss: string}
   *   The query the window comes back with.
   */
  public function agrees(string $authorizationUrl): array {
    parse_str((string) parse_url($authorizationUrl, PHP_URL_QUERY), $query);
    $client = $query['client_id'] ?? NULL;
    $state = $query['state'] ?? NULL;
    if (!is_string($client) || !is_string($state)) {
      throw new \LogicException('The window was opened at an address without client nor state');
    }

    return ['state' => $state, 'code' => 'code-of-' . $client, 'iss' => self::APP];
  }

  /**
   * Answers a call.
   *
   * @param string $method
   *   The HTTP method.
   * @param string $url
   *   The address called.
   * @param array<array-key, mixed> $headers
   *   The headers of the request, by name.
   * @param string|null $body
   *   What the request sends.
   *
   * @return Answer|null
   *   The answer. NULL when the call never arrives, or its answer.
   */
  public function answer(string $method, string $url, array $headers, ?string $body): ?array {
    $call = self::named($method, $url);
    $this->calls[] = $call;
    $passing = $this->passing[$call] ?? 0;
    if ($passing > 0) {
      $this->passing[$call] = $passing - 1;
    }
    elseif (array_key_exists($call, $this->refusals)) {
      $refusal = $this->refusals[$call];

      return $refusal === NULL ? NULL : self::refused($refusal['status'], $refusal['code'], $refusal['headers'], $refusal['params']);
    }
    $answer = match (TRUE) {
      $call === 'description' => self::answered(200, [
        'issuer' => self::APP,
        'authorization_endpoint' => self::APP . '/api/oauth/authorize',
        'token_endpoint' => self::APP . '/api/oauth/token',
        'registration_endpoint' => self::APP . '/api/oauth/register',
        'revocation_endpoint' => self::APP . '/api/oauth/revoke',
        'code_challenge_methods_supported' => ['S256'],
        'authorization_response_iss_parameter_supported' => TRUE,
      ]),
      $call === 'register' => self::answered(201, ['client_id' => 'client-' . ++$this->serial]),
      $call === 'token' => $this->token(self::form($body)),
      $call === 'revoke' => $this->revoke(self::form($body)),
      default => $this->authorized($call, $url, $headers, $body),
    };
    $unanswered = array_search($call, $this->unanswered, TRUE);
    if ($unanswered === FALSE) {
      return $answer;
    }
    array_splice($this->unanswered, $unanswered, 1);

    return NULL;
  }

  /**
   * Names a call, as in $calls.
   */
  private static function named(string $method, string $url): string {
    $path = explode('?', $url)[0];
    if (!str_starts_with($path, self::API)) {
      $last = basename($path);

      return $last === 'oauth-authorization-server' ? 'description' : $last;
    }
    $parts = explode('/', trim(substr($path, strlen(self::API)), '/'));

    return $method . ' ' . match (count($parts)) {
      1 => '/sites',
      2 => 'site',
      default => $parts[2],
    };
  }

  /**
   * Gives the tokens of a code, or of a refresh token.
   *
   * @param array<string, string> $form
   *   The form received.
   *
   * @return Answer
   *   The tokens, or why they are refused.
   */
  private function token(array $form): array {
    if ($form['grant_type'] === 'authorization_code') {
      return $form['code'] === 'code-of-' . $form['client_id'] ? $this->granted($form['client_id'], $this->workspace) : self::answered(400, ['error' => 'invalid_grant']);
    }
    $grant = $this->grants[$form['refresh_token']] ?? NULL;
    unset($this->grants[$form['refresh_token']]);
    $isOpen = $grant !== NULL && ($this->now)()->getTimestamp() < $grant['expiresAt'] - self::TOKEN_SECONDS + self::UNUSED_SECONDS;

    return $isOpen ? $this->granted($grant['client'], $grant['workspace']) : self::answered(400, ['error' => 'invalid_grant']);
  }

  /**
   * Gives new tokens to a client.
   *
   * @param string $client
   *   The client.
   * @param string $workspace
   *   The workspace they open.
   *
   * @return Answer
   *   The tokens.
   */
  private function granted(string $client, string $workspace): array {
    $serial = ++$this->serial;
    $this->grants['refresh-' . $serial] = [
      'client' => $client,
      'workspace' => $workspace,
      'access' => 'access-' . $serial,
      'expiresAt' => ($this->now)()->getTimestamp() + self::TOKEN_SECONDS,
    ];

    return self::answered(200, [
      'access_token' => 'access-' . $serial,
      'token_type' => 'Bearer',
      'expires_in' => self::TOKEN_SECONDS,
      'refresh_token' => 'refresh-' . $serial,
    ]);
  }

  /**
   * Withdraws a connection.
   *
   * @param array<string, string> $form
   *   The form received.
   *
   * @return Answer
   *   The answer: the same whatever the token.
   */
  private function revoke(array $form): array {
    unset($this->grants[$form['token']]);

    return self::done(200);
  }

  /**
   * Answers a call to the API, once its token is read.
   *
   * @param string $call
   *   The call, named as in $calls.
   * @param string $url
   *   The address called.
   * @param array<array-key, mixed> $headers
   *   The headers of the request, by name.
   * @param string|null $body
   *   What the request sends.
   *
   * @return Answer
   *   The refusal of the token, or what is answered in its workspace.
   */
  private function authorized(string $call, string $url, array $headers, ?string $body): array {
    foreach ($this->grants as $grant) {
      if (($headers['Authorization'] ?? NULL) === 'Bearer ' . $grant['access']) {
        return $grant['expiresAt'] <= ($this->now)()->getTimestamp() ? self::refused(401, 'TOKEN_EXPIRED') : $this->api($call, $url, $body, $grant['workspace']);
      }
    }

    return self::refused(401, 'INVALID_TOKEN');
  }

  /**
   * Answers a call to the API in a workspace.
   *
   * @param string $call
   *   The call, named as in $calls.
   * @param string $url
   *   The address called.
   * @param string|null $sent
   *   What the request sends.
   * @param string $workspace
   *   The workspace its token opens.
   *
   * @return Answer
   *   The answer.
   */
  private function api(string $call, string $url, ?string $sent, string $workspace): array {
    $body = json_decode($sent ?? '[]', TRUE, 16, JSON_THROW_ON_ERROR);
    if (!is_array($body)) {
      throw new \LogicException('A body is an object or an array');
    }
    if ($call === 'POST /sites') {
      return $this->createSite($body, $workspace);
    }
    if ($this->siteId === NULL || $this->holder !== $workspace || !str_contains($url, '/sites/' . $this->siteId)) {
      return self::refused(404, 'SITE_NOT_FOUND');
    }

    return match ($call) {
      'GET site' => self::answered(200, $this->site()),
      'PUT site' => $this->declare($body),
      'GET pages' => self::answered(200, array_map(static fn (string $url): array => [
        'url' => $url,
        'origin' => 'EXTENSION',
        'addedAt' => '2026-12-18T02:10:00Z',
      ], $this->pages)),
      'PUT pages' => $this->list($body),
      'PUT auto-verify' => $this->tick($body),
      'POST updates' => $this->update($body),
      'POST verifications' => $this->launch(NULL),
      'GET photo' => $this->photo(rawurldecode(explode('?url=', $url)[1] ?? '')),
      default => throw new \LogicException('Delta-QA has no ' . $call),
    };
  }

  /**
   * Answers the latest screenshot of a page.
   *
   * @param string $page
   *   The address of the page.
   *
   * @return Answer
   *   The image. A refusal before the first check.
   */
  private function photo(string $page): array {
    return $this->last === NULL
      ? self::refused(404, 'SITE_PHOTO_NOT_FOUND')
      : ['status' => 200, 'headers' => ['Content-Type' => 'image/jpeg'], 'body' => 'photo of ' . $page];
  }

  /**
   * Creates a site, or finds it again.
   *
   * There is one site by address in a workspace: the one connected last is the
   * only one it still knows.
   *
   * @param array<array-key, mixed> $body
   *   What the request sends.
   * @param string $workspace
   *   The workspace of the site.
   *
   * @return Answer
   *   The identifier of the site.
   */
  private function createSite(array $body, string $workspace): array {
    $url = is_string($body['url'] ?? NULL) ? $body['url'] : throw new \LogicException('A site has an address');
    $created = $this->siteId === NULL || $this->holder !== $workspace || $this->url !== $url;
    $this->url = $url;
    $this->holder = $workspace;
    $this->declare($body);
    if ($created) {
      $this->siteId = 'site-' . ++$this->serial;
      $this->pages = [];
      $this->boxes = self::HOLDS;
      $this->last = $this->failed = $this->check = NULL;
      $this->suspended = FALSE;
    }

    return self::answered($created ? 201 : 200, ['id' => $this->siteId]);
  }

  /**
   * Records what the site declares.
   *
   * @param array<array-key, mixed> $body
   *   What the request sends.
   *
   * @return Answer
   *   The answer.
   */
  private function declare(array $body): array {
    unset($body['url']);
    $this->declared = [];
    foreach ($body as $name => $value) {
      $this->declared[(string) $name] = $value;
    }

    return self::done(204);
  }

  /**
   * Replaces the pages of the site.
   *
   * @param array<array-key, mixed> $body
   *   What the request sends.
   *
   * @return Answer
   *   The answer.
   */
  private function list(array $body): array {
    $this->pages = [];
    foreach ($body as $page) {
      if (is_array($page) && is_string($page['url'] ?? NULL)) {
        $this->pages[] = $page['url'];
      }
    }

    return self::done(204);
  }

  /**
   * Sets the boxes of the site.
   *
   * @param array<array-key, mixed> $body
   *   What the request sends.
   *
   * @return Answer
   *   The answer.
   */
  private function tick(array $body): array {
    $this->boxes = [
      'core' => ($body['core'] ?? NULL) === TRUE,
      'extensions' => ($body['extensions'] ?? NULL) === TRUE,
      'theme' => ($body['theme'] ?? NULL) === TRUE,
    ];

    return self::done(204);
  }

  /**
   * Takes an update of the site.
   *
   * @param array<array-key, mixed> $body
   *   What the request sends.
   *
   * @return Answer
   *   The check launched, or why there is none.
   */
  private function update(array $body): array {
    $this->updates[] = $body;
    $box = match ($body['kind'] ?? NULL) {
      'CORE' => $this->boxes['core'],
      'EXTENSION' => $this->boxes['extensions'],
      'THEME' => $this->boxes['theme'],
      default => throw new \LogicException('An update without its kind'),
    };
    if ($this->suspended || !$box) {
      return self::done(204);
    }
    if ($this->check === 'running') {
      return self::refused(409, 'SITE_VERIFICATION_BUSY');
    }
    $items = [];
    foreach (is_array($body['items'] ?? NULL) ? $body['items'] : [] as $item) {
      if (is_array($item) && is_string($item['name'] ?? NULL) && is_string($item['from'] ?? NULL) && is_string($item['to'] ?? NULL)) {
        $items[] = $item['name'] . ' ' . $item['from'] . ' → ' . $item['to'];
      }
    }

    return $this->launch(implode(', ', $items));
  }

  /**
   * Launches a check, or joins the one that waits.
   *
   * @param string|null $update
   *   The update that launches it. NULL when a person does.
   *
   * @return Answer
   *   The check.
   */
  private function launch(?string $update): array {
    if ($this->suspended) {
      return self::refused(409, 'SITE_NOT_ACTIVE');
    }
    if ($this->pages === []) {
      return self::refused(409, 'SITE_WITHOUT_PAGE');
    }
    if ($this->check === NULL) {
      $this->check = $this->checksWait ? 'queued' : 'running';
      ++$this->checks;
    }
    if ($update !== NULL) {
      $this->launches[] = $update;
    }

    return self::answered(202, ['id' => 'job-' . ++$this->serial]);
  }

  /**
   * Returns the state of the site.
   *
   * @return array<string, mixed>
   *   Its fields, by name.
   */
  private function site(): array {
    return ['id' => $this->siteId, 'url' => $this->url, 'autoVerify' => $this->boxes] + $this->declared
      + ($this->last === NULL ? [] : ['lastVerification' => $this->last])
      + ($this->failed === NULL ? [] : ['lastFailedVerification' => $this->failed]);
  }

  /**
   * Reads a form.
   *
   * @param string|null $body
   *   What the request sends.
   *
   * @return array<string, string>
   *   The fields of the form, by name.
   */
  private static function form(?string $body): array {
    parse_str($body ?? '', $sent);
    $form = [];
    foreach (['grant_type', 'code', 'client_id', 'refresh_token', 'token'] as $name) {
      $form[$name] = is_string($sent[$name] ?? NULL) ? $sent[$name] : '';
    }

    return $form;
  }

  /**
   * Answers JSON.
   *
   * @param int $status
   *   The HTTP status.
   * @param array<array-key, mixed> $json
   *   What is answered.
   * @param array<string, string> $headers
   *   The headers of the answer, by name.
   *
   * @return Answer
   *   The answer.
   */
  private static function answered(int $status, array $json, array $headers = []): array {
    return [
      'status' => $status,
      'headers' => $headers + ['Content-Type' => 'application/json'],
      'body' => json_encode($json, JSON_THROW_ON_ERROR),
    ];
  }

  /**
   * Answers that it is done, without a word.
   *
   * @param int $status
   *   The HTTP status.
   *
   * @return Answer
   *   The answer.
   */
  private static function done(int $status): array {
    return ['status' => $status, 'headers' => [], 'body' => ''];
  }

  /**
   * Answers an error.
   *
   * @param int $status
   *   The HTTP status.
   * @param string $code
   *   The error code.
   * @param array<string, string> $headers
   *   The headers of the answer, by name.
   * @param array<string, mixed> $params
   *   What the refusal names.
   *
   * @return Answer
   *   The answer.
   */
  private static function refused(int $status, string $code, array $headers = [], array $params = []): array {
    return self::answered($status, [
      'code' => $code,
      'message' => 'Refused',
      'params' => (object) $params,
      'ticket' => 'T-' . $code,
    ], $headers);
  }

}
