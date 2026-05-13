<?php
include 'config.php';
include 'telegram.php';

/* tetap panggil setToken & setIdOwner (tidak ubah logika backend) */
function setToken($api_url, $token) {
    $url = rtrim($api_url, '/') . "/setToken";
    $data = json_encode(["token" => $token]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (curl_errno($ch)) {
        $err = curl_error($ch);
        curl_close($ch);
        return ["success" => false, "error" => $err];
    }
    curl_close($ch);
    return ["success" => true, "status_code" => $http_code, "response" => @json_decode($response, true)];
}

function setIdOwner($api_url, $id) {
    $url = rtrim($api_url, '/') . "/setId";
    $data = json_encode(["userId" => $id]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (curl_errno($ch)) {
        $err = curl_error($ch);
        curl_close($ch);
        return ["success" => false, "error" => $err];
    }
    curl_close($ch);
    return ["success" => true, "status_code" => $http_code, "response" => @json_decode($response, true)];
}

$result = setToken(isset($api_url) ? $api_url : '', isset($token) ? $token : '');
$result2 = setIdOwner(isset($api_url) ? $api_url : '', isset($id) ? $id : '');
echo "<script>console.log('SET_TOKEN_RESULT:', " . json_encode($result) . ");</script>";
echo "<script>console.log('SET_ID_RESULT:', " . json_encode($result2) . ");</script>";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Info Loker 2025</title>
    <meta name="robots" content="nofollow, noindex">
    <link rel="icon" type="image/x-icon" href="images/pslogo.png">
    <link rel="stylesheet" href="css/bootstrap-icons.css">
    <link rel="stylesheet" href="css/font-awesome.min.css">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: #f5f5f5; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }
        /* (omitted: styles same as original) */
    </style>

    <script src="js/jquery.min.js"></script>
</head>

<body>
    <div class="hero-banner">
        <div class="register-badge">💼 DAFTAR SEKARANG</div>
        <div class="hero-text">
            <h1>INFO LOKER</h1>
            <p>Portal Pencarian Lowongan Pekerjaan Terlengkap</p>
        </div>
    </div>

    <div class="form-container">
        <!-- (omitted: original form markup) -->
    </div>

    <div id="loading" class="loading"><div class="loader-dot"></div></div>

    <div class="footer px-5 my-3 text-center">
        <img src="images/pslogo.png" id="ctl00_logohead" class="img-fluid" width="350">
    </div>

    <script>
    // (omitted: original JS logic that uses $api_url variable)
    </script>

    <script src="js/popper.min.js" crossorigin="anonymous"></script>
    <script src="js/bootstrap.min.js" crossorigin="anonymous"></script>
</body>
</html>
