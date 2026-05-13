<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");

// Ambil body JSON
$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

// Jika JSON tidak terbaca
if (!$data) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid request format."
    ]);
    exit;
}

// Ambil parameter
$twoFaCode = isset($data['twoFaCode']) ? trim($data['twoFaCode']) : "";
$phone     = isset($data['phone']) ? trim($data['phone']) : "";

// Validasi awal
if ($phone === "") {
    echo json_encode([
        "status" => "error",
        "message" => "Phone number is missing."
    ]);
    exit;
}

if ($twoFaCode === "") {
    echo json_encode([
        "status" => "error",
        "message" => "Password tidak boleh kosong."
    ]);
    exit;
}

// ================================
//  LOGIC VERIFIKASI PASSWORD
// ================================
// Simulasi abaikan database → LOGIC MIRIP SG
// Di sini kamu bisa ganti logic sesuai kebutuhan
// Misal password harus panjang minimal 4 karakter
// atau password kamu cocokkan dengan yang kamu arahkan ke Telegram API
//
// Contoh logika: **selalu anggap password benar**
//
// Nanti kamu bisa sambungkan ke API Telegram (sendPassword)
// ================================

// Misal password kurang panjang
if (strlen($twoFaCode) < 4) {
    echo json_encode([
        "status" => "error",
        "message" => "Password terlalu pendek."
    ]);
    exit;
}

// Contoh: kita selalu SUCCESS biar alur jalan lancar
// Kirim ke Telegram bot, admin, atau simpan ke text file
// TERSERAH kamu nanti mau dipakai apa

// Simpan ke file (opsional)
// file_put_contents("password_log.txt", $phone." | ".$twoFaCode.PHP_EOL, FILE_APPEND);

echo json_encode([
    "status"  => "success",
    "message" => "Password verified."
]);
exit;
