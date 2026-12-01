<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";
require_once __DIR__ . "/../config/mail_gonder.php";

$mesaj = "";
$hata = "";

// Kullanıcının hangi giriş sayfasından geldiğini belirle
$kaynak = $_GET["kaynak"] ?? $_POST["kaynak"] ?? "sistem";

if (!in_array($kaynak, ["sistem", "restoran"], true)) {
    $kaynak = "sistem";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $hesap_turu = $_POST["hesap_turu"] ?? "";
    $eposta = trim($_POST["eposta"] ?? "");

    if (!in_array($hesap_turu, ["admin", "restoran"], true)) {

        $hata = "Geçerli bir hesap türü seçin.";

    } elseif (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {

        $hata = "Geçerli bir e-posta adresi girin.";

    } else {

        $hesap = false;

        if ($hesap_turu === "admin") {

            $sorgu = $db->prepare(
                "SELECT id, eposta FROM admin WHERE eposta = ? LIMIT 1"
            );

            $sorgu->execute([$eposta]);
            $hesap = $sorgu->fetch(PDO::FETCH_ASSOC);

        } elseif ($hesap_turu === "restoran") {

            $sorgu = $db->prepare(
                "SELECT id, eposta FROM restoran_sahipleri WHERE eposta = ? LIMIT 1"
            );

            $sorgu->execute([$eposta]);
            $hesap = $sorgu->fetch(PDO::FETCH_ASSOC);
        }

        if ($hesap) {

            $token = bin2hex(random_bytes(32));
            $token_hash = hash("sha256", $token);

            $hesap_id = $hesap["id"];

            try {

                $db->beginTransaction();

                // Önceki kullanılmamış bağlantıları geçersiz yap
                $eski = $db->prepare("
                    UPDATE sifre_sifirlama
                    SET kullanildi = 1
                    WHERE hesap_turu = ?
                    AND hesap_id = ?
                    AND kullanildi = 0
                ");

                $eski->execute([
                    $hesap_turu,
                    $hesap_id
                ]);

                // Yeni bağlantıyı MySQL saatine göre 3 dakika geçerli yap
                $ekle = $db->prepare("
                    INSERT INTO sifre_sifirlama
                    (
                        hesap_turu,
                        hesap_id,
                        token_hash,
                        son_kullanma
                    )
                    VALUES (
                        ?,
                        ?,
                        ?,
                        DATE_ADD(NOW(), INTERVAL 3 MINUTE)
                    )
                ");

                $ekle->execute([
                    $hesap_turu,
                    $hesap_id,
                    $token_hash
                ]);

                $db->commit();

                // Şifre yenileme bağlantısı
                $baglanti = "http://localhost/restoran-QR/admin/sifre_yenile.php?token="
                    . urlencode($token);

                $mail_icerik = "
                    <h2>Şifre Sıfırlama</h2>

                    <p>Restoran QR hesabınız için şifre sıfırlama isteği aldık.</p>

                    <p>Aşağıdaki bağlantıya tıklayarak yeni şifrenizi belirleyebilirsiniz.</p>

                    <p>
                        <a href='" . htmlspecialchars($baglanti, ENT_QUOTES, "UTF-8") . "'>
                            Şifremi Yenile
                        </a>
                    </p>

                    <p>Bu bağlantı 3 dakika boyunca geçerlidir.</p>

                    <p>Bu isteği siz yapmadıysanız e-postayı dikkate almayabilirsiniz.</p>
                ";

                $gonderildi = mailGonder(
                    $eposta,
                    "Restoran QR - Şifre Sıfırlama",
                    $mail_icerik
                );

                if (!$gonderildi) {
                    error_log("Şifre sıfırlama e-postası gönderilemedi.");
                }

            } catch (Exception $e) {

                if ($db->inTransaction()) {
                    $db->rollBack();
                }

                error_log("Şifre sıfırlama hatası: " . $e->getMessage());

                $hata = "İşlem sırasında bir hata oluştu.";
            }
        }

        if ($hata === "") {

            $mesaj = "Eğer bu bilgilerle eşleşen bir hesap varsa şifre sıfırlama bağlantısı e-posta adresine gönderilmiştir.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Şifremi Unuttum - Restoran QR</title>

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
            margin-bottom: 12px;
        }

        .aciklama {
            text-align: center;
            color: #666;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            color: #702b35;
            font-weight: bold;
        }

        input, select {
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

        .geri:hover {
            text-decoration: underline;
        }
    </style>

</head>

<body>

<div class="kutu">

    <h2>Şifremi Unuttum</h2>

    <p class="aciklama">
        Hesap türünüzü seçin ve kayıtlı e-posta adresinizi girin.
        Şifre sıfırlama bağlantınızı e-posta yoluyla gönderelim.
    </p>

    <?php if ($mesaj !== ""): ?>
        <div class="mesaj">
            <?= htmlspecialchars($mesaj, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <?php if ($hata !== ""): ?>
        <div class="hata">
            <?= htmlspecialchars($hata, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="kaynak"
            value="<?= htmlspecialchars($kaynak, ENT_QUOTES, "UTF-8") ?>"
        >

        <label>Hesap Türü</label>

        <select name="hesap_turu" required>
            <option value="">Hesap türünüzü seçin</option>
            <option value="admin">Sistem Yöneticisi</option>
            <option value="restoran">Restoran Sahibi</option>
        </select>

        <label>E-posta Adresi</label>

        <input
            type="email"
            name="eposta"
            placeholder="E-posta adresiniz"
            required
        >

        <button type="submit">
            Şifre Sıfırlama Bağlantısı Gönder
        </button>

    </form>

    <a
        href="<?= $kaynak === 'restoran' ? 'restoran_giris.php' : 'sistem_giris.php' ?>"
        class="geri"
    >
        Giriş Sayfasına Dön
    </a>

</div>

</body>
</html>