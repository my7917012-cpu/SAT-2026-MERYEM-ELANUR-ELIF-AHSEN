<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";
require_once __DIR__ . "/../config/mail_gonder.php";
require_once __DIR__ . "/../config/islem_kaydet.php";

// Yalnızca sistem yöneticisi erişebilir.
if (!isset($_SESSION["admin_id"])) {
    header("Location: sistem_giris.php");
    exit;
}

$mesaj = "";
$hata = "";

// Başvuru işlemleri.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $basvuru_id = filter_input(
        INPUT_POST,
        "basvuru_id",
        FILTER_VALIDATE_INT
    );

    $islem = $_POST["islem"] ?? "";
    $reddetme_nedeni = trim($_POST["reddetme_nedeni"] ?? "");

    $izin_verilen_islemler = [
        "onayla",
        "reddet",
        "onayi_geri_al",
        "reddetmeyi_geri_al"
    ];

    if (
        !$basvuru_id ||
        !in_array($islem, $izin_verilen_islemler, true)
    ) {
        $hata = "Geçersiz işlem.";

    } elseif (
        $islem === "reddet" &&
        $reddetme_nedeni === ""
    ) {
        $hata = "Başvuruyu reddetmek için reddetme nedeni yazmalısınız.";

    } else {

        try {

            // İşlem öncesinde başvuru bilgilerini al.
            $bilgiSorgu = $db->prepare(
                "SELECT
                    id,
                    ad_soyad,
                    restoran_adi,
                    eposta,
                    onay_durumu
                 FROM restoran_sahipleri
                 WHERE id = ?
                 LIMIT 1"
            );

            $bilgiSorgu->execute([$basvuru_id]);

            $basvuruBilgi = $bilgiSorgu->fetch(PDO::FETCH_ASSOC);

            if (!$basvuruBilgi) {

                $hata = "Başvuru bulunamadı.";

            } else {

                $eski_durum = "";
                $yeni_durum = "";
                $basari_mesaji = "";
                $mail_gonderilecek = false;
                $mail_konusu = "";
                $mail_icerigi = "";

                switch ($islem) {

                    case "onayla":

                        $eski_durum = "beklemede";
                        $yeni_durum = "onaylandi";

                        $basari_mesaji = "Başvuru başarıyla onaylandı.";

                        $mail_gonderilecek = true;
                        $mail_konusu = "Restoran Başvurunuz Onaylandı";

                        break;

                    case "reddet":

                        $eski_durum = "beklemede";
                        $yeni_durum = "reddedildi";

                        $basari_mesaji = "Başvuru reddedildi.";

                        $mail_gonderilecek = true;
                        $mail_konusu = "Restoran Başvurunuz Hakkında";

                        break;

                    case "onayi_geri_al":

                        $eski_durum = "onaylandi";
                        $yeni_durum = "beklemede";

                        $basari_mesaji = "Restoranın onayı geri alındı. Başvuru yeniden beklemeye alındı.";

                        break;

                    case "reddetmeyi_geri_al":

                        $eski_durum = "reddedildi";
                        $yeni_durum = "beklemede";

                        $basari_mesaji = "Reddetme işlemi geri alındı. Başvuru yeniden beklemeye alındı.";

                        break;
                }

                // Başvurunun mevcut durumunu kontrol et.
                if ($basvuruBilgi["onay_durumu"] !== $eski_durum) {

                    $hata = "Başvuru bulunamadı veya durumu daha önce değiştirilmiş.";

                } else {

                    // Yeni duruma göre reddetme nedenini kaydet veya temizle.
                    $kaydedilecek_neden = null;

                    if ($islem === "reddet") {
                        $kaydedilecek_neden = $reddetme_nedeni;
                    }

                    $guncelle = $db->prepare(
                        "UPDATE restoran_sahipleri
                         SET
                            onay_durumu = ?,
                            reddetme_nedeni = ?
                         WHERE id = ?
                         AND onay_durumu = ?"
                    );

                    $guncelle->execute([
                        $yeni_durum,
                        $kaydedilecek_neden,
                        $basvuru_id,
                        $eski_durum
                    ]);

                    if ($guncelle->rowCount() > 0) {

                        $mesaj = $basari_mesaji;

                        // İŞLEM KAYDI
                        $islem_turu = "";
                        $islem_aciklamasi = "";

                        switch ($islem) {

                            case "onayla":

                                $islem_turu = "Restoran Başvurusu Onaylama";

                                $islem_aciklamasi =
                                    "'" . $basvuruBilgi["restoran_adi"] .
                                    "' adlı restoranın başvurusu onaylandı.";

                                break;

                            case "reddet":

                                $islem_turu = "Restoran Başvurusu Reddetme";

                                $islem_aciklamasi =
                                    "'" . $basvuruBilgi["restoran_adi"] .
                                    "' adlı restoranın başvurusu reddedildi. " .
                                    "Reddetme nedeni: " . $reddetme_nedeni;

                                break;

                            case "onayi_geri_al":

                                $islem_turu = "Restoran Onayını Geri Alma";

                                $islem_aciklamasi =
                                    "'" . $basvuruBilgi["restoran_adi"] .
                                    "' adlı restoranın onayı geri alındı.";

                                break;

                            case "reddetmeyi_geri_al":

                                $islem_turu = "Restoran Reddini Geri Alma";

                                $islem_aciklamasi =
                                    "'" . $basvuruBilgi["restoran_adi"] .
                                    "' adlı restoranın reddedilme işlemi geri alındı.";

                                break;
                        }

                        if ($islem_turu !== "") {

                            islemKaydet(
                                $db,
                                $islem_turu,
                                $islem_aciklamasi
                            );
                        }

                        // Onay veya ret işlemlerinde e-posta gönder.
                        if ($mail_gonderilecek) {

                            $adSoyad = htmlspecialchars(
                                $basvuruBilgi["ad_soyad"],
                                ENT_QUOTES,
                                "UTF-8"
                            );

                            $restoranAdi = htmlspecialchars(
                                $basvuruBilgi["restoran_adi"],
                                ENT_QUOTES,
                                "UTF-8"
                            );

                            if ($islem === "onayla") {

                                $mail_icerigi = "
                                    <div style='font-family:Arial,sans-serif; max-width:600px; margin:auto; color:#333;'>

                                        <div style='background:#650017; color:white; padding:25px; text-align:center;'>
                                            <h2>Restoran QR</h2>
                                        </div>

                                        <div style='padding:25px; background:#fdf9f5;'>

                                            <h2 style='color:#218838;'>Başvurunuz Onaylandı!</h2>

                                            <p>Merhaba {$adSoyad},</p>

                                            <p>
                                                <strong>{$restoranAdi}</strong> için yaptığınız restoran başvurusu
                                                başarıyla onaylanmıştır.
                                            </p>

                                            <p>
                                                Artık restoran hesabınızla sisteme giriş yapabilirsiniz.
                                            </p>

                                            <p>
                                                Restoran QR sistemini kullanmaya başlayabilirsiniz.
                                            </p>

                                            <br>

                                            <p>İyi çalışmalar dileriz.</p>

                                            <strong>Restoran QR Yönetimi</strong>

                                        </div>

                                    </div>
                                ";

                            } elseif ($islem === "reddet") {

                                $neden = nl2br(
                                    htmlspecialchars(
                                        $reddetme_nedeni,
                                        ENT_QUOTES,
                                        "UTF-8"
                                    )
                                );

                                $mail_icerigi = "
                                    <div style='font-family:Arial,sans-serif; max-width:600px; margin:auto; color:#333;'>

                                        <div style='background:#650017; color:white; padding:25px; text-align:center;'>
                                            <h2>Restoran QR</h2>
                                        </div>

                                        <div style='padding:25px; background:#fdf9f5;'>

                                            <h2 style='color:#a32020;'>Başvurunuz Reddedildi</h2>

                                            <p>Merhaba {$adSoyad},</p>

                                            <p>
                                                <strong>{$restoranAdi}</strong> için yaptığınız restoran başvurusu
                                                maalesef onaylanmamıştır.
                                            </p>

                                            <div style='background:#ffe5e5; padding:18px; border-left:4px solid #a32020; margin:20px 0;'>

                                                <strong>Reddetme Nedeni:</strong>

                                                <p style='line-height:1.6; margin-bottom:0;'>
                                                    {$neden}
                                                </p>

                                            </div>

                                            <p>
                                                Gerekli düzenlemeleri yaptıktan sonra yeniden başvuru
                                                yapabilirsiniz.
                                            </p>

                                            <br>

                                            <p>İyi çalışmalar dileriz.</p>

                                            <strong>Restoran QR Yönetimi</strong>

                                        </div>

                                    </div>
                                ";
                            }

                            // E-posta adresini kontrol et.
                            $eposta = $basvuruBilgi["eposta"];

                            if (
                                !empty($eposta) &&
                                filter_var($eposta, FILTER_VALIDATE_EMAIL)
                            ) {

                                $mailSonuc = mailGonder(
                                    $eposta,
                                    $mail_konusu,
                                    $mail_icerigi
                                );

                                if ($mailSonuc) {

                                    $mesaj .= " Restoran sahibine bilgilendirme e-postası gönderildi.";

                                } else {

                                    $hata = "Başvuru durumu güncellendi ancak bilgilendirme e-postası gönderilemedi. E-posta ayarlarını kontrol edin.";

                                }

                            } else {

                                $hata = "Başvuru durumu güncellendi ancak restoran sahibinin e-posta adresi geçersiz.";

                            }
                        }

                    } else {

                        $hata = "Başvuru durumu değiştirilemedi.";

                    }
                }
            }

        } catch (PDOException $e) {

            error_log("Restoran başvuru işlemi hatası: " . $e->getMessage());

            $hata = "İşlem sırasında bir veritabanı hatası oluştu.";

        }
    }
}

// Başvuruları getir.
$sorgu = $db->query(
    "SELECT
        id,
        ad_soyad,
        restoran_adi,
        eposta,
        kullanici_adi,
        telefon,
        onay_durumu,
        reddetme_nedeni,
        olusturma_tarihi
     FROM restoran_sahipleri
     ORDER BY olusturma_tarihi DESC"
);

$basvurular = $sorgu->fetchAll(PDO::FETCH_ASSOC);

// Durumları Türkçe göster.
function durumYaz($durum) {

    switch ($durum) {

        case "beklemede":
            return "Beklemede";

        case "onaylandi":
            return "Onaylandı";

        case "reddedildi":
            return "Reddedildi";

        default:
            return $durum;
    }
}
?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Restoran Başvuruları</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
            background: #f4eee8;
            color: #333;
        }

        header {
            background: linear-gradient(120deg, #590014, #8b001e, #650017);
            color: white;
            padding: 28px 20px;
            border-bottom: 4px solid #c49a58;
        }

        .ust-kapsayici {
            max-width: 1300px;
            margin: auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
        }

        header h1 {
            margin: 0;
            font-size: 25px;
        }

        header p {
            color: #f0d9b5;
            margin: 8px 0 0;
            font-size: 14px;
        }

        .geri {
            display: inline-block;
            color: #fff;
            text-decoration: none;
            border: 1px solid #c49a58;
            padding: 10px 15px;
            border-radius: 6px;
            font-size: 13px;
            transition: 0.2s;
        }

        .geri:hover {
            background: #c49a58;
            color: #590014;
        }

        .container {
            width: 94%;
            max-width: 1300px;
            margin: 30px auto;
        }

        .sayfa-baslik {
            margin-bottom: 22px;
        }

        .sayfa-baslik h2 {
            color: #650017;
            font-size: 22px;
            margin: 0 0 8px;
        }

        .sayfa-baslik p {
            color: #777;
            font-size: 14px;
            margin: 0;
        }

        .istatistik {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .istatistik-kart {
            background: white;
            padding: 18px;
            border-radius: 9px;
            border-top: 3px solid #c49a58;
            box-shadow: 0 3px 12px rgba(70, 20, 20, 0.06);
        }

        .istatistik-kart span {
            display: block;
            color: #777;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .istatistik-kart strong {
            font-size: 24px;
            color: #650017;
        }

        .mesaj {
            padding: 14px 16px;
            margin-bottom: 18px;
            border-radius: 7px;
            font-size: 14px;
        }

        .basari {
            color: #176b32;
            background: #e4f7e9;
            border-left: 4px solid #218838;
        }

        .hata {
            color: #a32020;
            background: #ffe5e5;
            border-left: 4px solid #b71c1c;
        }

        .tablo-kapsayici {
            overflow-x: auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(70, 20, 20, 0.07);
            border-top: 4px solid #c49a58;
        }

        table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
        }

        th {
            background: #650017;
            color: white;
            padding: 16px 13px;
            text-align: left;
            font-size: 13px;
            white-space: nowrap;
        }

        td {
            padding: 14px 13px;
            border-bottom: 1px solid #eee5df;
            font-size: 13px;
            color: #444;
        }

        tbody tr:hover {
            background: #fcf7f3;
        }

        .durum {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .beklemede {
            color: #946200;
            background: #fff3cd;
        }

        .onaylandi {
            color: #176b32;
            background: #e1f5e6;
        }

        .reddedildi {
            color: #a32020;
            background: #ffe5e5;
        }

        .islem-formu {
            display: inline-block;
            margin: 2px;
        }

        .buton {
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            color: white;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
            transition: 0.2s;
        }

        .onayla {
            background: #218838;
        }

        .onayla:hover {
            background: #176b32;
        }

        .reddet {
            background: #a32020;
        }

        .reddet:hover {
            background: #7c1515;
        }

        .geri-al {
            background: #b47b20;
        }

        .geri-al:hover {
            background: #8e6017;
        }

        .tamamlandi {
            color: #888;
            font-size: 12px;
            white-space: nowrap;
        }

        .bos {
            padding: 45px 20px;
            text-align: center;
            background: white;
            border-radius: 10px;
            border-top: 4px solid #c49a58;
            box-shadow: 0 4px 15px rgba(70, 20, 20, 0.06);
        }

        .bos .ikon {
            font-size: 38px;
            margin-bottom: 12px;
        }

        .bos h3 {
            color: #650017;
            margin: 0 0 8px;
        }

        .bos p {
            color: #888;
            font-size: 14px;
        }

        footer {
            text-align: center;
            color: #999;
            font-size: 12px;
            padding: 25px 10px;
        }

        /* Özel Modal */

        .onay-modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(35, 0, 10, 0.65);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .onay-modal.aktif {
            display: flex;
        }

        .onay-kutu {
            width: 100%;
            max-width: 450px;
            background: #fff;
            border-radius: 14px;
            padding: 30px;
            text-align: center;
            border-top: 5px solid #c49a58;
            box-shadow: 0 15px 45px rgba(0, 0, 0, 0.25);
            animation: modalAc 0.2s ease;
        }

        @keyframes modalAc {
            from {
                opacity: 0;
                transform: translateY(15px) scale(0.97);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .onay-ikon {
            width: 65px;
            height: 65px;
            margin: 0 auto 18px;
            border-radius: 50%;
            background: #fff3cd;
            color: #946200;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
        }

        .onay-kutu h3 {
            color: #650017;
            font-size: 21px;
            margin: 0 0 12px;
        }

        .onay-kutu p {
            color: #777;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .neden-alani {
            display: none;
            text-align: left;
            margin-bottom: 20px;
        }

        .neden-alani.aktif {
            display: block;
        }

        .neden-alani label {
            display: block;
            color: #650017;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .neden-alani textarea {
            width: 100%;
            min-height: 110px;
            resize: vertical;
            border: 1px solid #d8c9bd;
            border-radius: 7px;
            padding: 12px;
            font-family: Arial, sans-serif;
            font-size: 14px;
            outline: none;
        }

        .neden-alani textarea:focus {
            border-color: #8b001e;
            box-shadow: 0 0 0 2px rgba(139, 0, 30, 0.1);
        }

        .neden-uyari {
            color: #a32020;
            font-size: 12px;
            margin-top: 6px;
            display: none;
        }

        .onay-butonlar {
            display: flex;
            justify-content: center;
            gap: 12px;
        }

        .modal-buton {
            padding: 11px 18px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            font-size: 13px;
        }

        .vazgec-buton {
            background: #eee5df;
            color: #555;
        }

        .vazgec-buton:hover {
            background: #ddd0c6;
        }

        .devam-buton {
            background: #650017;
            color: white;
        }

        .devam-buton:hover {
            background: #8b001e;
        }

        @media (max-width: 700px) {

            header {
                padding: 22px 16px;
            }

            .ust-kapsayici {
                align-items: flex-start;
                flex-direction: column;
            }

            header h1 {
                font-size: 21px;
            }

            .container {
                width: 94%;
                margin: 22px auto;
            }

            .istatistik {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .istatistik-kart {
                padding: 14px;
            }

            .istatistik-kart strong {
                font-size: 21px;
            }

            .sayfa-baslik h2 {
                font-size: 19px;
            }

            .onay-kutu {
                padding: 25px 20px;
            }

            .onay-butonlar {
                flex-direction: column-reverse;
            }

            .modal-buton {
                width: 100%;
            }
        }

    </style>

</head>

<body>

<header>

    <div class="ust-kapsayici">

        <div>
            <h1>Restoran Başvuruları</h1>
            <p>Sistem yöneticisi başvuru yönetim ekranı</p>
        </div>

        <a class="geri" href="sistem_paneli.php">
            ← Yönetici Paneline Dön
        </a>

    </div>

</header>

<div class="container">

    <div class="sayfa-baslik">
        <h2>Başvuru Yönetimi</h2>
        <p>Restoran sahiplerinin kayıt başvurularını inceleyebilir ve değerlendirebilirsiniz.</p>
    </div>

    <?php

        $bekleyen = 0;
        $onaylanan = 0;
        $reddedilen = 0;

        foreach ($basvurular as $b) {

            if ($b["onay_durumu"] === "beklemede") {
                $bekleyen++;
            } elseif ($b["onay_durumu"] === "onaylandi") {
                $onaylanan++;
            } elseif ($b["onay_durumu"] === "reddedildi") {
                $reddedilen++;
            }
        }

    ?>

    <div class="istatistik">

        <div class="istatistik-kart">
            <span>Toplam Başvuru</span>
            <strong><?= count($basvurular) ?></strong>
        </div>

        <div class="istatistik-kart">
            <span>Bekleyen Başvuru</span>
            <strong><?= $bekleyen ?></strong>
        </div>

        <div class="istatistik-kart">
            <span>Onaylanan Başvuru</span>
            <strong><?= $onaylanan ?></strong>
        </div>

    </div>

    <?php if ($mesaj !== ""): ?>

        <div class="mesaj basari">
            <?= htmlspecialchars($mesaj, ENT_QUOTES, "UTF-8") ?>
        </div>

    <?php endif; ?>

    <?php if ($hata !== ""): ?>

        <div class="mesaj hata">
            <?= htmlspecialchars($hata, ENT_QUOTES, "UTF-8") ?>
        </div>

    <?php endif; ?>

    <?php if (count($basvurular) > 0): ?>

        <div class="tablo-kapsayici">

            <table>

                <thead>

                    <tr>
                        <th>Ad Soyad</th>
                        <th>Restoran</th>
                        <th>E-posta</th>
                        <th>Kullanıcı Adı</th>
                        <th>Telefon</th>
                        <th>Başvuru Tarihi</th>
                        <th>Durum</th>
                        <th>İşlem</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($basvurular as $basvuru): ?>

                    <tr>

                        <td>
                            <?= htmlspecialchars($basvuru["ad_soyad"], ENT_QUOTES, "UTF-8") ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($basvuru["restoran_adi"], ENT_QUOTES, "UTF-8") ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($basvuru["eposta"], ENT_QUOTES, "UTF-8") ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($basvuru["kullanici_adi"], ENT_QUOTES, "UTF-8") ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($basvuru["telefon"] ?? "", ENT_QUOTES, "UTF-8") ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($basvuru["olusturma_tarihi"], ENT_QUOTES, "UTF-8") ?>
                        </td>

                        <td>

                            <span class="durum <?= htmlspecialchars($basvuru["onay_durumu"], ENT_QUOTES, "UTF-8") ?>">
                                <?= htmlspecialchars(durumYaz($basvuru["onay_durumu"]), ENT_QUOTES, "UTF-8") ?>
                            </span>

                        </td>

                        <td>

                            <?php if ($basvuru["onay_durumu"] === "beklemede"): ?>

                                <form method="POST" class="islem-formu">

                                    <input
                                        type="hidden"
                                        name="basvuru_id"
                                        value="<?= (int) $basvuru["id"] ?>"
                                    >

                                    <button
                                        class="buton onayla"
                                        type="button"
                                        onclick="onayPenceresiAc(this, 'onayla')"
                                    >
                                        ✓ Onayla
                                    </button>

                                </form>

                                <form method="POST" class="islem-formu">

                                    <input
                                        type="hidden"
                                        name="basvuru_id"
                                        value="<?= (int) $basvuru["id"] ?>"
                                    >

                                    <button
                                        class="buton reddet"
                                        type="button"
                                        onclick="onayPenceresiAc(this, 'reddet')"
                                    >
                                        ✕ Reddet
                                    </button>

                                </form>

                            <?php elseif ($basvuru["onay_durumu"] === "onaylandi"): ?>

                                <form method="POST" class="islem-formu">

                                    <input
                                        type="hidden"
                                        name="basvuru_id"
                                        value="<?= (int) $basvuru["id"] ?>"
                                    >

                                    <button
                                        class="buton geri-al"
                                        type="button"
                                        onclick="onayPenceresiAc(this, 'onayi_geri_al')"
                                    >
                                        ↩ Onayı Geri Al
                                    </button>

                                </form>

                            <?php elseif ($basvuru["onay_durumu"] === "reddedildi"): ?>

                                <form method="POST" class="islem-formu">

                                    <input
                                        type="hidden"
                                        name="basvuru_id"
                                        value="<?= (int) $basvuru["id"] ?>"
                                    >

                                    <button
                                        class="buton geri-al"
                                        type="button"
                                        onclick="onayPenceresiAc(this, 'reddetmeyi_geri_al')"
                                    >
                                        ↩ Reddetmeyi Geri Al
                                    </button>

                                    <?php if (!empty($basvuru["reddetme_nedeni"])): ?>

                                        <br>

                                        <small style="display:block; margin-top:8px; color:#a32020;">
                                            Reddetme nedeni kayıtlı
                                        </small>

                                    <?php endif; ?>

                                </form>

                            <?php else: ?>

                                <span class="tamamlandi">İşlem tamamlandı</span>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <div class="bos">

            <div class="ikon">📋</div>

            <h3>Henüz Başvuru Bulunmuyor</h3>

            <p>Sisteme henüz herhangi bir restoran başvurusu yapılmamış.</p>

        </div>

    <?php endif; ?>

</div>

<footer>
    © <?= date("Y") ?> Restoran Yönetim Sistemi
</footer>


<!-- ÖZEL İŞLEM PENCERESİ -->

<div class="onay-modal" id="onayModal">

    <div class="onay-kutu">

        <div class="onay-ikon">!</div>

        <h3 id="modalBaslik">İşlemi Onayla</h3>

        <p id="modalMesaj">
            Bu işlemi gerçekleştirmek istediğinizden emin misiniz?
        </p>

        <!-- Yalnızca reddetme işleminde görünür. -->

        <div class="neden-alani" id="nedenAlani">

            <label for="reddetmeNedeni">
                Reddetme Nedeni
            </label>

            <textarea
                id="reddetmeNedeni"
                placeholder="Restoran başvurusunun neden reddedildiğini açıklayın..."
            ></textarea>

            <div class="neden-uyari" id="nedenUyari">
                Lütfen reddetme nedenini yazın.
            </div>

        </div>

        <div class="onay-butonlar">

            <button
                type="button"
                class="modal-buton vazgec-buton"
                onclick="onayPenceresiKapat()"
            >
                Vazgeç
            </button>

            <button
                type="button"
                class="modal-buton devam-buton"
                id="modalDevam"
            >
                Evet, Devam Et
            </button>

        </div>

    </div>

</div>


<script>

let secilenForm = null;
let secilenIslem = null;

function onayPenceresiAc(buton, islem) {

    secilenForm = buton.closest("form");
    secilenIslem = islem;

    const baslik = document.getElementById("modalBaslik");
    const mesaj = document.getElementById("modalMesaj");
    const modal = document.getElementById("onayModal");

    const nedenAlani = document.getElementById("nedenAlani");
    const nedenInput = document.getElementById("reddetmeNedeni");
    const nedenUyari = document.getElementById("nedenUyari");

    nedenInput.value = "";
    nedenUyari.style.display = "none";

    nedenAlani.classList.remove("aktif");

    const metinler = {

        onayla: {
            baslik: "Başvuruyu Onayla",
            mesaj: "Bu restoran başvurusunu onaylamak istediğinizden emin misiniz?"
        },

        reddet: {
            baslik: "Başvuruyu Reddet",
            mesaj: "Başvuruyu reddetmeden önce lütfen reddetme nedenini yazın."
        },

        onayi_geri_al: {
            baslik: "Onayı Geri Al",
            mesaj: "Restoranın onayını geri almak istediğinizden emin misiniz? Bu işlem restoran sahibinin giriş erişimini engelleyecektir."
        },

        reddetmeyi_geri_al: {
            baslik: "Reddetmeyi Geri Al",
            mesaj: "Reddetme işlemini geri alarak bu başvuruyu yeniden değerlendirmeye açmak istiyor musunuz?"
        }

    };

    baslik.textContent = metinler[islem].baslik;
    mesaj.textContent = metinler[islem].mesaj;

    // Reddetme işleminde açıklama alanını göster.
    if (islem === "reddet") {
        nedenAlani.classList.add("aktif");
    }

    modal.classList.add("aktif");
}

function onayPenceresiKapat() {

    document.getElementById("onayModal").classList.remove("aktif");

    secilenForm = null;
    secilenIslem = null;
}

document.getElementById("modalDevam").addEventListener("click", function() {

    if (!secilenForm || !secilenIslem) {
        return;
    }

    // Reddetme nedeni boş bırakılamaz.
    if (secilenIslem === "reddet") {

        const nedenInput = document.getElementById("reddetmeNedeni");
        const nedenUyari = document.getElementById("nedenUyari");

        if (nedenInput.value.trim() === "") {

            nedenUyari.style.display = "block";
            nedenInput.focus();

            return;
        }

        const nedenHidden = document.createElement("input");

        nedenHidden.type = "hidden";
        nedenHidden.name = "reddetme_nedeni";
        nedenHidden.value = nedenInput.value.trim();

        secilenForm.appendChild(nedenHidden);
    }

    const islemInput = document.createElement("input");

    islemInput.type = "hidden";
    islemInput.name = "islem";
    islemInput.value = secilenIslem;

    secilenForm.appendChild(islemInput);

    secilenForm.submit();

});

document.getElementById("onayModal").addEventListener("click", function(e) {

    if (e.target === this) {
        onayPenceresiKapat();
    }

});

document.addEventListener("keydown", function(e) {

    if (e.key === "Escape") {
        onayPenceresiKapat();
    }

});

</script>

</body>
</html>