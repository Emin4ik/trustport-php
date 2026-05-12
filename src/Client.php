<?php declare(strict_types=1);

namespace Trustport;

/**
 * Trustport SDK for PHP — server-side helper for the Verify API (embedded widget mode).
 *
 *   use Trustport\Client;
 *   $tp = new Client(['apiKey' => getenv('TRUSTPORT_API_KEY')]);
 *
 *   $session = $tp->startSession(['subject' => $user->username]);
 *   $_SESSION['tp_claim'] = $session->claimToken;          // SERVER ONLY
 *   $_SESSION['tp_sid']   = $session->sid;
 *
 *   // ...later, after the widget reports onApproved:
 *   $result = $tp->verifySession([
 *       'sid'        => $_SESSION['tp_sid'],
 *       'claimToken' => $_SESSION['tp_claim'],
 *   ]);
 *   if ($result->ok) {
 *       // $result->subject is the verified user
 *   }
 */
final class Client
{
    private const DEFAULT_BASE_URL = 'https://trustport.vospen.com';
    private const SDK_VERSION      = '0.1.0';

    private string $apiKey;
    private string $baseUrl;
    private int $timeoutSeconds;

    /**
     * @param array{
     *   apiKey: string,
     *   baseUrl?: string,
     *   timeoutSeconds?: int,
     * } $options
     */
    public function __construct(array $options)
    {
        if (empty($options['apiKey']) || !is_string($options['apiKey'])) {
            throw new \InvalidArgumentException('Trustport: options[apiKey] is required.');
        }
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Trustport: ext-curl is required.');
        }
        $this->apiKey         = $options['apiKey'];
        $this->baseUrl        = rtrim($options['baseUrl'] ?? self::DEFAULT_BASE_URL, '/');
        $this->timeoutSeconds = (int)($options['timeoutSeconds'] ?? 10);
    }

    /**
     * Open a verification session bound to a partner subject (username/email/UUID).
     *
     * @param array{subject: string} $params
     * @throws TrustportException on HTTP errors (subject_not_enrolled, no_active_device, etc.)
     */
    public function startSession(array $params): VerifySession
    {
        if (empty($params['subject']) || !is_string($params['subject'])) {
            throw new \InvalidArgumentException('Trustport.startSession: subject is required.');
        }
        [$status, $body] = $this->httpJson('POST', '/v1/sessions', ['subject' => $params['subject']]);
        if ($status !== 200) {
            $this->throwForError($status, $body);
        }
        return new VerifySession(
            (string)$body['sid'],
            (string)$body['claim_token'],
            (string)$body['verify_url'],
            (string)$body['qr_url'],
            new \DateTimeImmutable((string)$body['expires_at'])
        );
    }

    /**
     * Confirm whether a session has been approved by the bound phone.
     * Single-use: a second call after success returns ['ok' => false, 'status' => 'claimed'].
     *
     * @param array{sid: string, claimToken: string} $params
     * @throws TrustportException on transport / auth / invalid-claim errors
     */
    public function verifySession(array $params): VerifyResult
    {
        if (empty($params['sid']) || empty($params['claimToken'])) {
            throw new \InvalidArgumentException('Trustport.verifySession: sid and claimToken are required.');
        }
        $path = '/v1/sessions/' . rawurlencode((string)$params['sid']) . '/verify';
        [$status, $body] = $this->httpJson('POST', $path, ['claim_token' => (string)$params['claimToken']]);

        if ($status === 200 && isset($body['ok']) && $body['ok'] === true) {
            return VerifyResult::approved(
                (string)$body['subject'],
                (string)$body['user_id'],
                new \DateTimeImmutable((string)$body['verified_at'])
            );
        }
        if ($status === 200 && isset($body['ok']) && $body['ok'] === false) {
            return VerifyResult::pending((string)($body['status'] ?? 'pending'));
        }
        if ($status === 409 && isset($body['error']) && $body['error'] === 'already_claimed') {
            return VerifyResult::pending('claimed');
        }
        $this->throwForError($status, $body);
        // unreachable
        return VerifyResult::pending('unknown'); // @phpstan-ignore-line
    }

    // ---- internals ---------------------------------------------------------

    /**
     * @return array{0:int,1:array<string,mixed>|null}
     */
    private function httpJson(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init();
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: trustport/sdk-php/' . self::SDK_VERSION,
        ];
        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->baseUrl . $path,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => max(1, (int)floor($this->timeoutSeconds / 2)),
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($body !== null) {
            $json = json_encode($body, JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                curl_close($ch);
                throw new TrustportException('encode_error', 0, 'encode_error');
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        }
        $raw    = curl_exec($ch);
        $errno  = curl_errno($ch);
        $err    = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || !is_string($raw)) {
            throw new TrustportException($err ?: 'network_error', 0, 'network_error');
        }
        $decoded = null;
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                $decoded = ['error' => 'invalid_json_response', 'raw' => $raw];
            }
        }
        return [$status, $decoded];
    }

    /**
     * @param array<string,mixed>|null $body
     */
    private function throwForError(int $status, ?array $body): void
    {
        $code = (is_array($body) && isset($body['error']) && is_string($body['error']))
            ? $body['error']
            : ('http_' . $status);
        throw new TrustportException($code, $status, $code, $body);
    }
}
