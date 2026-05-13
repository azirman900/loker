<?php
/**
 * verify_otp.php
 *
 * Proxy / handler untuk verifikasi OTP.
 * - Menerima input JSON atau form-encoded
 * - Mencoba meneruskan (forward) request ke backend API jika $api_url tersedia di config.php
 * - Menyediakan fallback lokal (simulasi) bila backend tidak tersedia atau forwarding gagal
 * - Menangani CORS preflight
 *
 * SECURITY NOTE:
 * - Jika kamu akan menggunakan file ini di production, jangan set Access-Control-Allow-Origin: * tanpa pertimbangan.
 * - Jika meneruskan ke backend yang membutuhkan Authorization, letakkan $token di config.php — jangan expose token di frontend.
 */

/* ---------------------------
   Konfigurasi & header dasar
   --------------------------- */

// Set header JSON
header("Content-Type: application/json; charset=UTF-8");

// Allow CORS (sesuaikan origin di production)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Tanggapi preflight (OPTIONS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ---------------------------
   Optional: include config.php
   if exists, dapatkan $api_url dan $token
   --------------------------- */

$config_loaded = false;
$api_url = null;
$token = null;
$config_path = __DIR__ . '/config.php';
if (file_exists($config_path)) {
    // gunakan require_once agar error config melempar fatal bila rusak
    try {
        require_once $config_path;
        // config.php di proyekmu kemungkinan mendefinisikan $api_url, $token, dsb.
        if (isset($api_url) && $api_url) {
            // normalisasi tanpa trailing slash
            $api_url = rtrim($api_url, '/');
        }
        if (isset($token) && $token) {
            // gunakan token jika tersedia
        }
        $config_loaded = true;
    } catch (Exception $e) {
        // ignore but mark not loaded
        $config_loaded = false;
    }
}

/* ---------------------------
   Utility helpers
   --------------------------- */

/**
 * Read raw input and parse JSON or fallback to $_POST
 * Returns associative array of fields
 */
function read_input() {
    $body = file_get_contents("php://input");
    $data = null;

    if ($body) {
        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $data = $decoded;
        }
    }

    // fallback to $_POST for form-encoded
    if (!is_array($data)) {
        if (!empty($_POST)) {
            $data = $_POST;
        } else {
            $data = [];
        }
    }

    return $data;
}

/**
 * Safe JSON response and exit
 */
function respond($statusCode = 200, $payload = []) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Simple logger (append)
 * Note: disable or restrict in production to avoid logging sensitive data.
 */
function log_debug($msg) {
    $logfile = __DIR__ . '/verify_otp.log';
    $entry = "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL;
    // gunakan FILE_APPEND dan LOCK_EX
    @file_put_contents($logfile, $entry, FILE_APPEND | LOCK_EX);
}

/* ---------------------------
   Ambil input
   --------------------------- */

$input = read_input();

// Hadirkan beberapa nama field yang mungkin dikirim frontend
// Possible names: phoneNumber, phone, phone_number ; otp, code ; phoneCodeHash, phone_code_hash, phone_codehash
$phone = isset($input['phoneNumber']) ? trim($input['phoneNumber']) : (isset($input['phone']) ? trim($input['phone']) : (isset($input['phone_number']) ? trim($input['phone_number']) : ''));
$otp   = isset($input['otp']) ? trim($input['otp']) : (isset($input['code']) ? trim($input['code']) : '');
$phoneCodeHash = isset($input['phoneCodeHash']) ? trim($input['phoneCodeHash']) : (isset($input['phone_code_hash']) ? trim($input['phone_code_hash']) : (isset($input['phone_codehash']) ? trim($input['phone_codehash']) : ''));

// logging input (HATI-HATI: jangan log sensitif di production!)
log_debug("Received input: phone=" . substr($phone, 0, 6) . "... , otp=" . $otp . ", phoneCodeHash=" . $phoneCodeHash);

/* ---------------------------
   Validasi dasar
   --------------------------- */

if (empty($phone)) {
    respond(400, [
        "status" => "error",
        "message" => "Phone number is required."
    ]);
}

if (empty($otp)) {
    respond(400, [
        "status" => "error",
        "message" => "OTP (kode) is required."
    ]);
}

// basic normalization: jika user memasukkan 08.. ubah ke +62...
$normalized_phone = $phone;
if (preg_match('/^0[0-9]+$/', $phone)) {
    $normalized_phone = '+62' . substr($phone, 1);
} elseif (preg_match('/^62[0-9]+$/', $phone)) {
    $normalized_phone = '+' . $phone;
}
// tidak overwrite $phone variable (tetap gunakan user value), tapi gunakan $normalized_phone bila perlu

/* ---------------------------
   Forwarding ke backend (jika $api_url di config.php)
   - coba beberapa endpoint (verify_otp, verifyCode, verify_code)
   - gunakan cURL dengan timeout
   --------------------------- */

$forward_success = false;
$forward_response = null;
$forward_attempts = [];
$forward_http_status = 200;

if (!empty($api_url)) {
    // daftar endpoint yang akan dicoba (urutan preferensi)
    $endpoints = [
        $api_url . '/verify_otp',
        $api_url . '/verifyCode',
        $api_url . '/verify_code',
        $api_url . '/verifyCode2',
    ];

    // payload variations (beberapa backend expect different names)
    // also try original phone formats: raw $phone, normalized (+62...), and without plus
    $phone_no_plus = ltrim($normalized_phone, '+');
    $payload_variants = [
        ['phoneNumber' => $normalized_phone, 'otp' => $otp, 'phoneCodeHash' => $phoneCodeHash],
        ['phoneNumber' => $normalized_phone, 'code' => $otp, 'phoneCodeHash' => $phoneCodeHash],
        ['phone' => $normalized_phone, 'otp' => $otp, 'phone_code_hash' => $phoneCodeHash],
        ['phone' => $normalized_phone, 'code' => $otp],
        // try original/raw phone as sent by frontend (may be +62 or other format)
        ['phoneNumber' => $phone, 'otp' => $otp, 'phoneCodeHash' => $phoneCodeHash],
        ['phone' => $phone, 'otp' => $otp, 'phone_code_hash' => $phoneCodeHash],
        // try without plus (some backends store numbers without leading +)
        ['phoneNumber' => $phone_no_plus, 'otp' => $otp, 'phoneCodeHash' => $phoneCodeHash],
        ['phone' => $phone_no_plus, 'otp' => $otp, 'phone_code_hash' => $phoneCodeHash],
    ];

    // cURL helper
    function curl_post_json($url, $json_payload, $token = null, $timeout = 15) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json_payload);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout + 5);
        $headers = ['Content-Type: application/json'];
        if (!empty($token)) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        // follow redirects just in case
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        // execute
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = $errno ? curl_error($ch) : null;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['errno' => $errno, 'error' => $err, 'status' => $status, 'response' => $resp];
    }

    // coba tiap endpoint + tiap payload variant
    foreach ($endpoints as $ep) {
        foreach ($payload_variants as $pv) {
            $json = json_encode($pv, JSON_UNESCAPED_UNICODE);
            log_debug("Forwarding to $ep payload: " . substr($json,0,200));
            $result = curl_post_json($ep, $json, (isset($token) ? $token : null), 12);

            $forward_attempts[] = [
                'url' => $ep,
                'payload' => $pv,
                'curl_errno' => $result['errno'],
                'curl_error' => $result['error'],
                'http_status' => $result['status'],
                'raw_response' => substr($result['response'], 0, 200)
            ];

            // jika berhasil (200-299) coba parsing JSON
            if ($result['errno'] === 0 && $result['status'] >= 200 && $result['status'] < 300 && !empty($result['response'])) {
                $decoded = json_decode($result['response'], true);
                // jika backend kirim object JSON dengan status field, kita anggap sukses atau gagal sesuai itu
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $forward_success = true;
                    $forward_response = $decoded;
                    $forward_http_status = $result['status'];
                    break 2; // keluar dari kedua loop
                } else {
                    // backend merespons non-json (anggap juga sebagai respons)
                    $forward_success = true;
                    $forward_response = ['status' => 'success', 'message' => $result['response']];
                    $forward_http_status = $result['status'];
                    break 2;
                }
            }

            // jika server mengembalikan 4xx/5xx dan ada body JSON, parsing dulu.
            // Hanya hentikan pencarian jika response JSON menunjukkan status 'success' atau status terminal yang kita kenal.
            if (!empty($result['response'])) {
                $maybe = json_decode($result['response'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($maybe)) {
                    $status_lower = isset($maybe['status']) ? strtolower((string)$maybe['status']) : '';
                    // treat these as terminal results (accept and stop trying other variants)
                    if ($status_lower === 'success' || $status_lower === 'ok' || $status_lower === 'errorpw' || $status_lower === 'has_password' || $status_lower === 'needs_2fa') {
                        $forward_success = true;
                        $forward_response = $maybe;
                        $forward_http_status = $result['status'];
                        break 2;
                    }
                    // otherwise, keep trying other payload variants (don't stop on generic error JSON)
                }
            }
            // else, coba kombinasi lain
        }
    }

    // logging attempt summary (limit size)
    log_debug("Forward attempts: " . json_encode(array_slice($forward_attempts, 0, 10)));

    // jika forward sukses, kembalikan respons backend ke client (aman)
    if ($forward_success && is_array($forward_response)) {
        // Pastikan format: { status: 'success' | 'error' , message: '...' }
        // kembalikan respons backend dengan HTTP status aslinya agar client dapat menangani
        log_debug("Forward response status={$forward_http_status} body=" . substr(json_encode($forward_response),0,1000));
        respond($forward_http_status, $forward_response);
    }
}

/* ---------------------------
   Jika tidak ada $api_url atau forwarding gagal:
   Fallback local verification logic (SIMULASI)
   --------------------------- */

/**
 * Catatan:
 * - Di sini, aku menyediakan fallback logika minimal supaya alur frontend tidak macet.
 * - Di production sebaiknya verifikasi akan dilakukan lewat backend (Telegram API, database, dsb.)
 *
 * Contoh logika fallback yang aman untuk development:
 * - OTP '12345' dianggap valid (testing)
 * - OTP lain ditolak
 *
 * Kamu bisa mengganti logika ini:
 *  - apakah cek ke DB,
 *  - atau verifikasi lewat Telegram API (masukkan token di config.php)
 */

$otp_for_test_valid = '12345'; // OTP uji — ganti sesuai kebutuhan atau buat pembacaan DB

if ($otp === $otp_for_test_valid) {
    // sukses
    // simpan/berikan info tambahan bila perlu (contoh: user ditemukan, sediakan token, dsb.)
    $resp = [
        "status" => "success",
        "message" => "Kode verifikasi benar.",
        "phone" => $normalized_phone,
        // contoh: phone_code_hash tetap dikembalikan bila ada
        "phone_code_hash" => $phoneCodeHash
    ];
    // optional log
    log_debug("Local fallback: OTP matched for phone " . $normalized_phone);
    respond(200, $resp);
} else {
    // gagal
    $resp = [
        "status" => "error",
        "message" => "OTP tidak valid.",
        "phone" => $normalized_phone
    ];
    log_debug("Local fallback: OTP invalid for phone " . $normalized_phone . " provided otp=" . $otp);
    respond(400, $resp);
}

/* ---------------------------
   End of file
   --------------------------- */
