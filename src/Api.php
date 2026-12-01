<?php

declare(strict_types=1);

function ApiError(string $message, ?string $description = null, array $data = [], int $statusCode = 0): array
{
    return [
        "statusCode" => $statusCode,
        "errorMessage" => $message,
        "error" => ["description" => $description ?: $message],
    ] + $data;
}

function ApiSuccess(string $message, array $data = []): array
{
    return ["statusCode" => 1, "message" => $message] + $data;
}

function JsonClientUrl(string $url, string|array $data = "", string $method = "GET", array $options = []): mixed
{
    $method = strtoupper($method);
    if ($method !== "GET" && is_array($data)) {
        $data = _CommonFunctionPhpMakerCall("JsonEncode", $data);
    }
    if ($method !== "GET") {
        $options["headers"] = array_merge([
            "Accept" => "application/json",
            "Content-Type" => "application/json",
        ], $options["headers"] ?? []);
    }
    return _CommonFunctionPhpMakerCall("ClientUrl", $url, $data, $method, $options);
}

function JsonResponseDecode(string $response): mixed
{
    try {
        return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        return null;
    }
}

/**
 * FCM HTTP v1 notification. Optional google/auth and guzzlehttp/guzzle dependencies.
 * Defaults to validation only. Returns sanitized status, never credentials or tokens.
 * FCM acceptance does not guarantee device delivery.
 */
function FcmSendNotification(
    string $projectId,
    string $credentialsPath,
    string $target,
    string $title,
    string $body,
    bool $validateOnly = true,
    string $targetType = "token"
): array {
    $fail = static fn(string $code, int $http = 0): array => [
        "accepted" => false, "code" => $code, "http" => $http,
        "validateOnly" => $validateOnly
    ];
    if (!preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/D', $projectId)
        || !in_array($targetType, ["token", "topic"], true)
        || !preg_match($targetType === "topic" ? '/^[a-zA-Z0-9_.~%-]{1,900}$/D' : '/^[a-zA-Z0-9:_-]{20,4096}$/D', $target)
        || trim($title) === "" || trim($body) === ""
        || strlen($title) + strlen($body) > 3000
        || !preg_match('//u', $title . $body)) {
        return $fail("INVALID_INPUT");
    }
    if (!class_exists(\Google\Auth\Credentials\ServiceAccountCredentials::class)
        || !class_exists(\GuzzleHttp\Client::class)) {
        return $fail("DEPENDENCY_MISSING");
    }
    if ($credentialsPath === "" || !is_file($credentialsPath) || !is_readable($credentialsPath)) {
        return $fail("CREDENTIALS_UNREADABLE");
    }
    static $cached = [];
    try {
        $json = json_decode((string) file_get_contents($credentialsPath), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($json) || ($json["type"] ?? null) !== "service_account"
            || ($json["project_id"] ?? null) !== $projectId
            || !is_string($json["client_email"] ?? null) || !is_string($json["private_key"] ?? null)
            || ($json["token_uri"] ?? null) !== "https://oauth2.googleapis.com/token") {
            return $fail("CREDENTIALS_INVALID");
        }
        $client = new \GuzzleHttp\Client([
            "timeout" => 5, "connect_timeout" => 3,
            "allow_redirects" => false, "verify" => true
        ]);
        $key = hash("sha256", $projectId . "\0" . $json["client_email"] . "\0" . $json["private_key"]);
        if (($cached[$key]["until"] ?? 0) <= time()) {
            $credentials = new \Google\Auth\Credentials\ServiceAccountCredentials(
                "https://www.googleapis.com/auth/firebase.messaging", $json
            );
            $auth = $credentials->fetchAuthToken(\Google\Auth\HttpHandler\HttpHandlerFactory::build($client));
            if (!is_string($auth["access_token"] ?? null) || $auth["access_token"] === "") {
                return $fail("AUTH_FAILED");
            }
            $cached[$key] = [
                "token" => $auth["access_token"],
                "until" => time() + max(0, min(3500, (int) ($auth["expires_in"] ?? 0) - 60))
            ];
        }
    } catch (\Throwable $e) {
        return $fail("AUTH_FAILED");
    }
    try {
        $response = $client->post("https://fcm.googleapis.com/v1/projects/" . $projectId . "/messages:send", [
            "http_errors" => false,
            "headers" => ["Authorization" => "Bearer " . $cached[$key]["token"], "Accept" => "application/json"],
            "json" => [
                "validate_only" => $validateOnly,
                "message" => [
                    $targetType => $target,
                    "notification" => ["title" => $title, "body" => $body],
                    "android" => ["ttl" => "3600s"]
                ]
            ]
        ]);
        $http = $response->getStatusCode();
        $result = json_decode((string) $response->getBody(), true);
        if ($http >= 200 && $http < 300 && is_string($result["name"] ?? null)) {
            return ["accepted" => true, "code" => $validateOnly ? "VALIDATED" : "ACCEPTED",
                "http" => $http, "validateOnly" => $validateOnly];
        }
        $code = $result["error"]["status"] ?? "HTTP_ERROR";
        foreach (($result["error"]["details"] ?? []) as $detail) {
            if (($detail["@type"] ?? "") === "type.googleapis.com/google.firebase.fcm.v1.FcmError") {
                $code = $detail["errorCode"] ?? $code;
                break;
            }
        }
        if ($http === 401) {
            unset($cached[$key]);
        }
        return $fail(is_string($code) && preg_match('/^[A-Z_]{1,64}$/D', $code) ? $code : "HTTP_ERROR", $http);
    } catch (\Throwable $e) {
        // A timed-out request might already have been accepted; do not blindly retry.
        return $fail("TRANSPORT_UNKNOWN");
    }
}
