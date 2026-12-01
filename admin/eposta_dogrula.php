<?php
require_once __DIR__ . "/../config/baglanti.php";

$basari = false;
$mesaj = "";

$token = trim($_GET["token"] ?? "");

if ($token === "" || !preg_match('/^[a-f0-9]{64}$/', $token)) {

    $mesaj = "Geçersiz e-posta doğrulama bağlantısı.";

} else {

    $token_hash = hash("sha256", $token);

    try {

        $db->beginTransaction();

        // Doğrulama bağlantısını kontrol et.
        $sorgu = $db->prepare("
            SELECT id, restoran_sahibi_id
            FROM restoran_eposta_dogrulama
            WHERE token_hash = ?
              AND kullanildi = 0
              AND son_kullanma > NOW()
            LIMIT 1
            FOR UPDATE
        ");

        $sorgu->execute([$token_hash]);

        $kayit = $sorgu->fetch(PDO::FETCH_ASSOC);

        if (!$kayit) {

            throw new Exception(
                "Bu doğrulama bağlantısının süresi dolmuş veya daha önce kullanılmış."
            );

        }

        // Restoran sahibinin e-posta adresini doğrula.
        $guncelle = $db->prepare("
            UPDATE restoran_sahipleri
            SET eposta_dogrulandi = 1
            WHERE id = ?
        ");

        $guncelle->execute([
            $kayit["restoran_sahibi_id"]
        ]);

        // Doğrulama bağlantısını kullanılmış olarak işaretle.
        $kullan = $db->prepare("
            UPDATE restoran_eposta_dogrulama
            SET kullanildi = 1
            WHERE id = ?
        ");

        $kullan->execute([
            $kayit["id"]
        ]);

        $db->commit();

        $basari = true;

        $mesaj = "E-posta adresiniz başarıyla doğrulandı!";

    } catch (Exception $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        error_log("E-posta doğrulama hatası: " . $e->getMessage());

        $mesaj = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>E-posta Doğrulama - Restoran QR</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
            background: #f4eee8;
            font-family: Arial, sans-serif;
        }

        .kutu {
            width: 100%;
            max-width: 450px;
            padding: 40px 35px;
            background: white;
            border-radius: 12px;
            border-top: 5px solid #c49a58;
            box-shadow: 0 8px 25px rgba(70, 0, 20, 0.13);
            text-align: center;
        }

        .ikon {
            width: 65px;
            height: 65px;
            margin: 0 auto 20px;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 32px;
            font-weight: bold;
        }

        .basari-ikon {
            background: #e4f7e9;
            color: #176b32;
        }

        .hata-ikon {
            background: #fff0f0;
            color: #a00020;
        }

        h2 {
            color: #650017;
            margin-bottom: 15px;
        }

        p {
            color: #666;
            font-size: 14px;
            line-height: 1.8;
            margin: 0;
        }

        .basari-mesaji {
            color: #176b32;
            font-weight: bold;
            font-size: 17px;
            margin-bottom: 12px;
        }

        .yonetici-mesaji {
            background: #f8f2e9;
            border: 1px solid #eadcc7;
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
            color: #650017;
            font-size: 14px;
            line-height: 1.7;
        }

        .hata-mesaji {
            color: #a00020;
            font-size: 15px;
            line-height: 1.7;
        }
    </style>
</head>

<body>

<div class="kutu">

    <?php if ($basari): ?>

        <div class="ikon basari-ikon">
            ✓
        </div>

        <h2>Doğrulama Başarılı</h2>

        <p class="basari-mesaji">
            E-posta adresiniz başarıyla doğrulandı!
        </p>

        <div class="yonetici-mesaji">
            Restoran hesabınız, yönetici onayından sonra kullanıma açılacaktır.
        </div>

    <?php else: ?>

        <div class="ikon hata-ikon">
            !
        </div>

        <h2>Doğrulama Başarısız</h2>

        <p class="hata-mesaji">
            <?= htmlspecialchars($mesaj, ENT_QUOTES, "UTF-8") ?>
        </p>

    <?php endif; ?>

</div>

</body>
</html>