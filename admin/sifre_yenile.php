<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";

$hata = "";
$basari = "";

$token = trim($_GET["token"] ?? $_POST["token"] ?? "");

if ($token === "" || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    die("Geçersiz şifre sıfırlama bağlantısı.");
}

$token_hash = hash("sha256", $token);

$sorgu = $db->prepare("
    SELECT id, hesap_turu, hesap_id
    FROM sifre_sifirlama
    WHERE token_hash = ?
      AND kullanildi = 0
      AND son_kullanma > NOW()
    LIMIT 1
");

$sorgu->execute([$token_hash]);
$kayit = $sorgu->fetch(PDO::FETCH_ASSOC);

if (!$kayit) {
    die("Bu bağlantının süresi dolmuş veya daha önce kullanılmış. Yeni bir şifre sıfırlama isteği oluşturun.");
}

// Hesap türüne göre giriş sayfasını belirle.
if ($kayit["hesap_turu"] === "restoran") {
    $girisSayfasi = "restoran_giris.php";
} elseif ($kayit["hesap_turu"] === "admin") {
    $girisSayfasi = "sistem_giris.php";
} else {
    die("Geçersiz hesap türü.");
}

if (empty($_SESSION["sifre_csrf"])) {
    $_SESSION["sifre_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrf = $_POST["csrf_token"] ?? "";
    $yeni_sifre = $_POST["yeni_sifre"] ?? "";
    $sifre_tekrar = $_POST["sifre_tekrar"] ?? "";

    if (!hash_equals($_SESSION["sifre_csrf"], $csrf)) {

        $hata = "Güvenlik doğrulaması başarısız.";

    } elseif (strlen($yeni_sifre) < 6) {

        $hata = "Şifreniz en az 6 karakter olmalıdır.";

    } elseif ($yeni_sifre !== $sifre_tekrar) {

        $hata = "Girdiğiniz şifreler eşleşmiyor.";

    } else {

        if ($kayit["hesap_turu"] === "admin") {
            $tablo = "admin";
        } elseif ($kayit["hesap_turu"] === "restoran") {
            $tablo = "restoran_sahipleri";
        } else {
            $tablo = null;
        }

        if ($tablo === null) {

            $hata = "Geçersiz hesap türü.";

        } else {

            try {

                $db->beginTransaction();

                $kontrol = $db->prepare("
                    SELECT id
                    FROM sifre_sifirlama
                    WHERE id = ?
                      AND token_hash = ?
                      AND kullanildi = 0
                      AND son_kullanma > NOW()
                    LIMIT 1
                    FOR UPDATE
                ");

                $kontrol->execute([
                    $kayit["id"],
                    $token_hash
                ]);

                if (!$kontrol->fetch()) {
                    throw new Exception("Şifre sıfırlama bağlantısı artık geçerli değil.");
                }

                $hashli_sifre = password_hash(
                    $yeni_sifre,
                    PASSWORD_DEFAULT
                );

                $guncelle = $db->prepare("
                    UPDATE $tablo
                    SET sifre = ?
                    WHERE id = ?
                ");

                $guncelle->execute([
                    $hashli_sifre,
                    $kayit["hesap_id"]
                ]);

                if ($guncelle->rowCount() !== 1) {
                    throw new Exception("Hesap güncellenemedi.");
                }

                $kullan = $db->prepare("
                    UPDATE sifre_sifirlama
                    SET kullanildi = 1
                    WHERE id = ?
                ");

                $kullan->execute([$kayit["id"]]);

                $db->commit();

                $basari = "Şifreniz başarıyla değiştirildi. Yeni şifrenizle giriş yapabilirsiniz.";

                unset($_SESSION["sifre_csrf"]);

            } catch (Exception $e) {

                if ($db->inTransaction()) {
                    $db->rollBack();
                }

                error_log("Şifre yenileme hatası: " . $e->getMessage());

                $hata = "Şifre değiştirilirken bir hata oluştu. Lütfen tekrar deneyin.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Yeni Şifre Belirle - Restoran QR</title>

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
            background: #f7f1e8;
            font-family: Arial, sans-serif;
        }

        .kutu {
            width: 90%;
            max-width: 420px;
            padding: 35px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.10);
        }

        h2 {
            text-align: center;
            color: #702b35;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            color: #702b35;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-bottom: 18px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 15px;
        }

        button {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 7px;
            background: #702b35;
            color: white;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #57202a;
        }

        .mesaj, .hata {
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
            line-height: 1.5;
        }

        .mesaj {
            background: #e7f5e9;
            color: #246b32;
        }

        .hata {
            background: #fbe8e8;
            color: #a12626;
        }

        .geri {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #702b35;
            text-decoration: none;
            font-size: 14px;
        }
    </style>

</head>

<body>

<div class="kutu">

    <h2>Yeni Şifre Belirle</h2>

    <?php if ($hata !== ""): ?>
        <div class="hata">
            <?= htmlspecialchars($hata) ?>
        </div>
    <?php endif; ?>

    <?php if ($basari !== ""): ?>

        <div class="mesaj">
            <?= htmlspecialchars($basari) ?>
        </div>

        <a href="<?= htmlspecialchars($girisSayfasi) ?>" class="geri">
            Giriş Sayfasına Dön
        </a>

    <?php else: ?>

        <form method="POST">

            <input
                type="hidden"
                name="token"
                value="<?= htmlspecialchars($token) ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["sifre_csrf"]) ?>"
            >

            <label>Yeni Şifre</label>

            <input
                type="password"
                name="yeni_sifre"
                placeholder="En az 6 karakter"
                minlength="6"
                required
            >

            <label>Yeni Şifre Tekrar</label>

            <input
                type="password"
                name="sifre_tekrar"
                placeholder="Yeni şifrenizi tekrar girin"
                minlength="6"
                required
            >

            <button type="submit">
                Şifremi Değiştir
            </button>

        </form>

    <?php endif; ?>

</div>

</body>
</html>