<?php

session_start();

require_once __DIR__ . "/../config/baglanti.php";
require_once __DIR__ . "/../config/islem_kaydet.php";

// ÇIKIŞ İŞLEMİNİ KAYDET
if (isset($_SESSION["admin_id"])) {

    islemKaydet(
        $db,
        "Çıkış",
        "Sistem yöneticisi çıkış yaptı."
    );
}

// Oturumdaki tüm bilgileri temizle
$_SESSION = [];

// Oturum çerezini temizle
if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Oturumu tamamen sonlandır
session_destroy();

// Sistem yöneticisi giriş ekranına dön
header("Location: sistem_giris.php");
exit;

?>