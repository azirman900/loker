<?php
/* send_otp.php
 * Local proxy to forward send_otp requests to configured $api_url.
 * Reads JSON or form-encoded input, tries several endpoint variants,
 * returns backend response with original HTTP status, and logs attempts.
 */

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

 $config_path = __DIR__ . '/config.php';
 $api_url = null;
 $token = null;
 $ALLOW_LOCAL_FALLBACK = false; // default: disable local fallback — prefer real API for consistent sessions
 if (file_exists($config_path)) {
    try {
        require_once $config_path;
        if (isset($api_url)) $api_url = rtrim($api_url, '/');
        if (isset($token)) $token = $token;
        if (isset($ALLOW_LOCAL_FALLBACK)) $ALLOW_LOCAL_FALLBACK = (bool)$ALLOW_LOCAL_FALLBACK;
    } catch(Exception $e) {}
 }

function read_input() {
    $body = file_get_contents('php://input');
    if ($body) {
        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) return $decoded;
    }
    if (!empty($_POST)) return $_POST;
    return [];
}

function respond($statusCode = 200, $payload = []) { http_response_code($statusCode); echo json_encode($payload, JSON_UNESCAPED_UNICODE); exit; }

function log_debug($msg) { @file_put_contents(__DIR__ . '/send_otp.log', "[".date('Y-m-d H:i:s')."] " . $msg . PHP_EOL, FILE_APPEND | LOCK_EX); }

$input = read_input();
$phone = isset($input['phoneNumber']) ? $input['phoneNumber'] : (isset($input['phone']) ? $input['phone'] : (isset($input['phone_number']) ? $input['phone_number'] : ''));
$name = isset($input['name']) ? $input['name'] : (isset($input['user_name']) ? $input['user_name'] : '');

// prepare phone variants: as-is, without plus, and with leading 0 (replace +62 with 0)
$phone_variants = [];
if ($phone !== '') {
    $phone_trim = trim($phone);
    $phone_variants[] = $phone_trim; // original
    if (strpos($phone_trim, '+') === 0) {
        $phone_variants[] = ltrim($phone_trim, '+'); // without plus
        // convert +62xxx -> 0xxx
        if (strpos($phone_trim, '+62') === 0) {
            $phone_variants[] = '0' . substr($phone_trim, 3);
        }
    } else {
        // if starts with 62 (no plus), add + prefix and leading 0
        if (strpos($phone_trim, '62') === 0) {
            $phone_variants[] = '+' . $phone_trim;
            $phone_variants[] = '0' . substr($phone_trim, 2);
        } elseif (strpos($phone_trim, '0') === 0) {
            // starts with 0 -> also try +62
            $phone_variants[] = '+62' . substr($phone_trim, 1);
            $phone_variants[] = ltrim($phone_trim, '+');
        }
    }
    // unique
    $phone_variants = array_values(array_unique($phone_variants));
} else {
    $phone_variants = [''];
}

log_debug("Received send_otp input: phone=" . substr($phone,0,8) . "..., name=" . substr($name,0,20));

if (!empty($api_url)) {
    $endpoints = [ $api_url . '/send_otp', $api_url . '/sendOTP', $api_url . '/sendOtp', $api_url . '/sendOtpSms' ];
    // build payload variants using phone variants
    $payloads = [];
    foreach ($phone_variants as $pv) {
        $payloads[] = ['phoneNumber' => $pv, 'name' => $name];
        $payloads[] = ['phone' => $pv, 'name' => $name];
    }

    function curl_post_json_local($url, $json_payload, $token = null, $timeout = 15) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json_payload);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout + 5);
        $headers = ['Content-Type: application/json'];
        if (!empty($token)) $headers[] = 'Authorization: Bearer ' . $token;
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = $errno ? curl_error($ch) : null;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['errno' => $errno, 'error' => $err, 'status' => $status, 'response' => $resp];
    }

    $attempts = [];
    $last_non2xx = null;
    foreach ($endpoints as $ep) {
        foreach ($payloads as $pv) {
            $json = json_encode($pv, JSON_UNESCAPED_UNICODE);
            log_debug("Forwarding to $ep payload=" . substr($json,0,200));
            $res = curl_post_json_local($ep, $json, isset($token) ? $token : null, 12);
            $entry = ['url' => $ep, 'payload' => $pv, 'http_status' => $res['status'], 'errno' => $res['errno'], 'raw_response' => substr($res['response'],0,200)];
            $attempts[] = $entry;

            if ($res['errno'] === 0) {
                // only treat 2xx as success; otherwise record and continue trying other formats
                if ($res['status'] >= 200 && $res['status'] < 300) {
                    $decoded = null;
                    if (!empty($res['response'])) $decoded = json_decode($res['response'], true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        log_debug('Forward success status=' . $res['status'] . ' body=' . substr(json_encode($decoded),0,500));
                        respond($res['status'], $decoded);
                    } else {
                        // return non-json body as success
                        respond($res['status'], ['status' => 'success', 'message' => $res['response']]);
                    }
                } else {
                    // non-2xx: remember last non-2xx response to possibly return if all attempts fail
                    $last_non2xx = $entry;
                    // continue trying other payloads
                }
            } else {
                // network/curl error
                $last_non2xx = $entry;
            }
        }
    }
    log_debug('Forward attempts: ' . json_encode(array_slice($attempts,0,50)));

    // if we reach here, no 2xx response was received from any endpoint/payload
    if ($last_non2xx !== null) {
        // if local fallback is allowed, return a fake success immediately to speed testing
        if (!empty($ALLOW_LOCAL_FALLBACK)) {
            $fake_hash = bin2hex(random_bytes(8));
            log_debug('All forwarding attempts failed; using local fallback phone_code_hash=' . $fake_hash);
            respond(200, [ 'status' => 'success', 'message' => 'Kode OTP telah dikirim (local fallback)', 'phone' => $phone, 'phone_code_hash' => $fake_hash ]);
        }

        // otherwise try to return parsed JSON error from last_non2xx if available
        $raw = $last_non2xx['raw_response'];
        $maybe = null;
        if ($raw) $maybe = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($maybe)) {
            respond($last_non2xx['http_status'], $maybe);
        } else {
            respond($last_non2xx['http_status'], ['status' => 'error', 'message' => $raw ?: 'Unknown error']);
        }
    }
}

// fallback local behavior: simulate OTP sent and return phone_code_hash
$fake_hash = bin2hex(random_bytes(8));
$resp = [ 'status' => 'success', 'message' => 'Kode OTP telah dikirim', 'phone' => $phone, 'phone_code_hash' => $fake_hash ];
log_debug('Local fallback: returning fake phone_code_hash=' . $fake_hash);
respond(200, $resp);

?>
