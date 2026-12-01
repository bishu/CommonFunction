<?php
declare(strict_types=1);

// Isolated test doubles. No Composer autoload, network or real credentials.
namespace Google\Auth\Credentials {
    class ServiceAccountCredentials {
        public static int $calls = 0;
        public function __construct($scope, $json) {}
        public function fetchAuthToken($handler): array {
            self::$calls++;
            return ['access_token' => 'fake-oauth-token', 'expires_in' => 3600];
        }
    }
}
namespace Google\Auth\HttpHandler {
    class HttpHandlerFactory { public static function build($client) { return null; } }
}
namespace GuzzleHttp {
    class Client {
        public static array $request = [];
        public static int $status = 200;
        public static array $reply = ['name' => 'projects/test-project/messages/123'];
        public static bool $throw = false;
        public function __construct(array $options) {}
        public function post($url, $options) {
            self::$request = [$url, $options];
            if (self::$throw) { throw new \RuntimeException('fake network timeout'); }
            return new class {
                public function getStatusCode() { return Client::$status; }
                public function getBody() { return json_encode(Client::$reply); }
            };
        }
    }
}
namespace {
    require_once dirname(__DIR__) . '/src/Api.php';
    function check(bool $condition, string $label): void {
        if (!$condition) { throw new RuntimeException($label); }
        echo "PASS: $label\n";
    }
    $token = str_repeat('a', 32);
    $path = tempnam(sys_get_temp_dir(), 'fcm-test-');
    try {
        check(FcmSendNotification('bad', $path, $token, 'Title', 'Body')['code'] === 'INVALID_INPUT', 'invalid project');
        check(FcmSendNotification('test-project', $path, 'bad', 'Title', 'Body')['code'] === 'INVALID_INPUT', 'invalid token');
        check(FcmSendNotification('test-project', $path, $token, 'Title', str_repeat('x', 3001))['code'] === 'INVALID_INPUT', 'oversized payload');
        check(FcmSendNotification('test-project', $path . '.missing', $token, 'Title', 'Body')['code'] === 'CREDENTIALS_UNREADABLE', 'missing credentials');
        file_put_contents($path, '{}');
        check(FcmSendNotification('test-project', $path, $token, 'Title', 'Body')['code'] === 'CREDENTIALS_INVALID', 'invalid credentials');
        file_put_contents($path, json_encode(['type' => 'service_account', 'project_id' => 'test-project', 'client_email' => 'test@example.invalid', 'private_key' => 'fake-key', 'token_uri' => 'https://oauth2.googleapis.com/token']));
        $result = FcmSendNotification('test-project', $path, $token, 'Title', 'Body');
        check($result['accepted'] && $result['code'] === 'VALIDATED' && \GuzzleHttp\Client::$request[1]['json']['validate_only'] === true, 'default validation only');
        check(\GuzzleHttp\Client::$request[0] === 'https://fcm.googleapis.com/v1/projects/test-project/messages:send', 'correct endpoint');
        $result = FcmSendNotification('test-project', $path, 'test-topic', 'Title', 'Body', false, 'topic');
        check($result['code'] === 'ACCEPTED' && \GuzzleHttp\Client::$request[1]['json']['message']['topic'] === 'test-topic' && \GuzzleHttp\Client::$request[1]['json']['validate_only'] === false, 'explicit topic send (mock)');
        check(\Google\Auth\Credentials\ServiceAccountCredentials::$calls === 1, 'OAuth cache reuse');
        \GuzzleHttp\Client::$status = 404;
        \GuzzleHttp\Client::$reply = ['error' => ['status' => 'NOT_FOUND', 'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]];
        check(FcmSendNotification('test-project', $path, $token, 'Title', 'Body')['code'] === 'UNREGISTERED', 'FCM error extraction');
        \GuzzleHttp\Client::$throw = true;
        check(FcmSendNotification('test-project', $path, $token, 'Title', 'Body')['code'] === 'TRANSPORT_UNKNOWN', 'ambiguous transport error');
        check(ApiSuccess('ok') === ['statusCode' => 1, 'message' => 'ok'], 'ApiSuccess compatibility');
        check(JsonResponseDecode('{"a":1}') === ['a' => 1], 'JSON decoding compatibility');
    } finally { unlink($path); }
}
