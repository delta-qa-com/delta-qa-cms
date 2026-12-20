<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

/*
 * A stand-in for Delta-QA in the end-to-end test, run by the built-in server of PHP:
 *
 * - its authorization server, strict where OAuth 2.1 is: a client registers (RFC 7591), the browser is sent back at
 *   once with a code — the person says yes —, the code is exchanged only with its PKCE verifier, its return address
 *   and the CMS API as resource (RFC 8707);
 * - the CMS API, passed to a mock of the contract that refuses a request the contract does not describe; every call
 *   is written in a log the test reads.
 */

declare(strict_types=1);

const ISSUER = 'http://localhost:8090';
const API = ISSUER . '/api/cms/v1';
const MOCK = 'http://127.0.0.1:4010';
const STATE = '/tmp/fake-delta-qa.json';
const LOG = '/tmp/fake-delta-qa.log';

$method = $_SERVER['REQUEST_METHOD'];
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

match (true) {
    $method === 'GET' && $path === '/.well-known/oauth-authorization-server' => metadata(),
    $method === 'POST' && $path === '/oauth/register' => register(),
    $method === 'GET' && $path === '/oauth/authorize' => authorize(),
    $method === 'POST' && $path === '/oauth/token' => token(),
    $method === 'POST' && $path === '/oauth/revoke' => revoke(),
    str_starts_with($path, '/api/cms/v1/') => api($method, substr($path, strlen('/api/cms/v1'))),
    default => json(404, ['error' => 'not_found']),
};

function metadata(): void
{
    json(200, [
        'issuer' => ISSUER,
        'authorization_endpoint' => ISSUER . '/oauth/authorize',
        'token_endpoint' => ISSUER . '/oauth/token',
        'registration_endpoint' => ISSUER . '/oauth/register',
        'revocation_endpoint' => ISSUER . '/oauth/revoke',
        'response_types_supported' => ['code'],
        'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'code_challenge_methods_supported' => ['S256'],
        'token_endpoint_auth_methods_supported' => ['none'],
        'authorization_response_iss_parameter_supported' => true,
    ]);
}

function register(): void
{
    $client = json_decode((string) file_get_contents('php://input'), true);
    $uris = $client['redirect_uris'] ?? null;
    if (!is_array($uris) || count($uris) !== 1 || ($client['token_endpoint_auth_method'] ?? null) !== 'none') {
        refuse('invalid_client_metadata', 'one return address, a public client');
    }
    $state = state();
    $id = 'client-' . bin2hex(random_bytes(8));
    $state['clients'][$id] = $uris[0];
    save($state);
    record('POST', '/oauth/register', ['client_name' => $client['client_name'] ?? null, 'redirect_uri' => $uris[0]], 201);
    json(201, ['client_id' => $id, 'redirect_uris' => $uris, 'token_endpoint_auth_method' => 'none']);
}

function authorize(): void
{
    $query = $_GET;
    $state = state();
    $return = $state['clients'][$query['client_id'] ?? ''] ?? null;
    if ($return === null || ($query['redirect_uri'] ?? null) !== $return) {
        json(400, ['error' => 'invalid_request', 'error_description' => 'unknown client or return address']);
    }
    foreach (['response_type' => 'code', 'code_challenge_method' => 'S256', 'resource' => API] as $name => $expected) {
        if (($query[$name] ?? null) !== $expected) {
            json(400, ['error' => 'invalid_request', 'error_description' => $name . ' is not ' . $expected]);
        }
    }
    if (!is_string($query['code_challenge'] ?? null) || !is_string($query['state'] ?? null)) {
        json(400, ['error' => 'invalid_request', 'error_description' => 'no code_challenge or no state']);
    }
    $code = 'code-' . bin2hex(random_bytes(8));
    $state['codes'][$code] = ['client' => $query['client_id'], 'challenge' => $query['code_challenge'], 'return' => $return];
    save($state);
    record('GET', '/oauth/authorize', ['client_id' => $query['client_id']], 302);
    header('Location: ' . $return . (str_contains($return, '?') ? '&' : '?')
        . http_build_query(['code' => $code, 'state' => $query['state'], 'iss' => ISSUER]), true, 302);
}

function token(): void
{
    $form = $_POST;
    $state = state();
    if (($form['resource'] ?? null) !== API) {
        refuse('invalid_target', 'the resource is not the CMS API');
    }
    if (($form['grant_type'] ?? null) === 'authorization_code') {
        $code = $state['codes'][$form['code'] ?? ''] ?? null;
        unset($state['codes'][$form['code'] ?? '']);
        save($state);
        $verifier = (string) ($form['code_verifier'] ?? '');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if ($code === null || $code['client'] !== ($form['client_id'] ?? null)
            || $code['return'] !== ($form['redirect_uri'] ?? null) || !hash_equals($code['challenge'], $challenge)) {
            refuse('invalid_grant', 'unknown code, or another client, return address or verifier');
        }
    } elseif (($form['grant_type'] ?? null) === 'refresh_token') {
        if (!str_starts_with((string) ($form['refresh_token'] ?? ''), 'refresh-')) {
            refuse('invalid_grant', 'unknown refresh token');
        }
    } else {
        refuse('unsupported_grant_type', 'authorization_code or refresh_token');
    }
    record('POST', '/oauth/token', ['grant_type' => $form['grant_type']], 200);
    json(200, [
        'access_token' => 'access-' . bin2hex(random_bytes(16)),
        'token_type' => 'Bearer',
        'expires_in' => 3600,
        'refresh_token' => 'refresh-' . bin2hex(random_bytes(16)),
    ]);
}

function revoke(): void
{
    record('POST', '/oauth/revoke', [], 200);
    http_response_code(200);
}

/**
 * Passes a call of the CMS API to the mock of the contract. A new site is answered as created (201).
 */
function api(string $method, string $path): void
{
    $body = (string) file_get_contents('php://input');
    $headers = ['Accept: application/json'];
    foreach (['HTTP_AUTHORIZATION' => 'Authorization', 'CONTENT_TYPE' => 'Content-Type'] as $key => $name) {
        if (isset($_SERVER[$key])) {
            $headers[] = $name . ': ' . $_SERVER[$key];
        }
    }
    if ($method === 'POST' && $path === '/sites') {
        $headers[] = 'Prefer: code=201';
    }
    $curl = curl_init(MOCK . $path . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''));
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
    ]);
    if ($body !== '') {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    $answer = curl_exec($curl);
    if ($answer === false) {
        record($method, '/api/cms/v1' . $path, json_decode($body, true), 502);
        json(502, ['code' => 'INTERNAL_ERROR', 'message' => 'the mock of the contract did not answer: ' . curl_error($curl)]);
    }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $type = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    record($method, '/api/cms/v1' . $path, json_decode($body, true), $status, isset($_SERVER['HTTP_AUTHORIZATION']));
    http_response_code($status);
    if (is_string($type)) {
        header('Content-Type: ' . $type);
    }
    echo $answer;
}

/**
 * Writes one call in the log: its method, its path, its body, the status answered. Never a token.
 */
function record(string $method, string $path, mixed $body, int $status, bool $bearer = false): void
{
    file_put_contents(LOG, json_encode([
        'method' => $method,
        'path' => $path,
        'bearer' => $bearer,
        'status' => $status,
        'body' => $body,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
}

/** @return array{clients: array<string, string>, codes: array<string, array{client: string, challenge: string, return: string}>} */
function state(): array
{
    $state = is_file(STATE) ? json_decode((string) file_get_contents(STATE), true) : null;

    return is_array($state) ? $state : ['clients' => [], 'codes' => []];
}

function save(array $state): void
{
    file_put_contents(STATE, json_encode($state));
}

function refuse(string $error, string $description): never
{
    json(400, ['error' => $error, 'error_description' => $description]);
}

function json(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}
