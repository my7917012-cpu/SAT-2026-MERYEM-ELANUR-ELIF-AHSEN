<?php

function islemKaydet(
    PDO $db,
    string $islem_turu,
    string $aciklama
): bool {

    if (
        isset($_SESSION["admin_id"]) &&
        (int)$_SESSION["admin_id"] > 0
    ) {
        $kullanici_turu = "sistem";
        $kullanici_id = (int)$_SESSION["admin_id"];
        $restoran_id = null;

    } elseif (
        isset($_SESSION["restoran_sahibi_id"]) &&
        isset($_SESSION["restoran_id"])
    ) {
        $kullanici_turu = "restoran";
        $kullanici_id = (int)$_SESSION["restoran_sahibi_id"];
        $restoran_id = (int)$_SESSION["restoran_id"];

    } else {
        return false;
    }

    $ip_adresi = $_SERVER["REMOTE_ADDR"] ?? null;

    try {

        $sorgu = $db->prepare("
            INSERT INTO islem_kayitlari (
                kullanici_turu,
                kullanici_id,
                restoran_id,
                islem_turu,
                aciklama,
                ip_adresi
            ) VALUES (?, ?, ?, ?, ?, ?)
        ");

        return $sorgu->execute([
            $kullanici_turu,
            $kullanici_id,
            $restoran_id,
            $islem_turu,
            $aciklama,
            $ip_adresi
        ]);

    } catch (PDOException $e) {
        error_log("İşlem kayıt hatası: " . $e->getMessage());
        return false;
    }
}