<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";
require_once __DIR__ . "/../config/mail_gonder.php";

$mesaj = "";
$hata = "";

// Kullanıcının hangi giriş sayfasından geldiğini belirle.
// Bu bilgi yalnızca geri dönüş bağlantısında kullanılacak.
$kaynak = $_GET["kaynak"] ?? $_POST["kaynak"] ?? "sistem";

if (!in_array($kaynak, ["sistem", "restoran"], true)) {
    $kaynak = "sistem";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $eposta = trim($_POST["eposta"] ?? "");

    if (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {

        $hata = "Geçerli bir e-posta adresi girin.";

    } else {

        try {

            // E-posta adresine göre sistem yöneticisini ara.
            $adminSorgu = $db->prepare("
                SELECT id, eposta
                FROM admin
                WHERE eposta = ?
                LIMIT 1
            ");

            $adminSorgu->execute([$eposta]);

            $admin = $adminSorgu->fetch(PDO::FETCH_ASSOC);

            // E-posta adresine göre restoran sahibini ara.
            $restoranSorgu = $db->prepare("
                SELECT id, eposta
                FROM restoran_sahipleri
                WHERE eposta = ?
                LIMIT 1
            ");

            $restoranSorgu->execute([$eposta]);

            $restoran = $restoranSorgu->fetch(PDO::FETCH_ASSOC);

            // Bulunan hesapları listele.
            $hesaplar = [];

            if ($admin) {

                $hesaplar[] = [
                    "hesap_turu" => "admin",
                    "hesap_id" => $admin["id"]
                ];
            }

            if ($restoran) {

                $hesaplar[] = [
                    "hesap_turu" => "restoran",
                    "hesap_id" => $restoran["id"]
                ];
            }

            // En az bir hesap bulunduysa token oluştur.
            if (!empty($hesaplar)) {

                $baglantilar = [];

                $db->beginTransaction();

                foreach ($hesaplar as $hesap) {

                    $hesap_turu = $hesap["hesap_turu"];
                    $hesap_id = $hesap["hesap_id"];

                    // Güvenli token oluştur.
                    $token = bin2hex(random_bytes(32));

                    $token_hash = hash("sha256", $token);

                    // Önceki kullanılmamış bağlantıları geçersiz yap.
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

                    // Yeni şifre sıfırlama kaydı oluştur.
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

                    // Şifre yenileme bağlantısı.
                    $baglanti = "http://localhost/restoran-QR/admin/sifre_yenile.php?token="
                        . urlencode($token);

                    $baglantilar[] = [
                        "hesap_turu" => $hesap_turu,
                        "baglanti" => $baglanti
                    ];
                }

                $db->commit();

                // E-posta içeriğini oluştur.
                $mail_icerik = "
                    <h2>Şifre Sıfırlama</h2>

                    <p>
                        Restoran QR hesabınız için şifre sıfırlama
                        isteği aldık.
                    </p>

                    <p>
                        Aşağıdaki bağlantılardan ilgili hesabınızın
                        şifresini yenileyebilirsiniz.
                    </p>
                ";

                foreach ($baglantilar as $bilgi) {

                    if ($bilgi["hesap_turu"] === "admin") {

                        $hesap_adi = "Sistem Yöneticisi";

                    } else {

                        $hesap_adi = "Restoran Sahibi";
                    }

                    $mail_icerik .= "
                        <hr>

                        <h3>" . $hesap_adi . "</h3>

                        <p>
                            <a href='" .
                            htmlspecialchars(
                                $bilgi["baglanti"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) .
                            "'>
                                Şifremi Yenile
                            </a>
                        </p>
                    ";
                }

                $mail_icerik .= "
                    <p>
                        Şifre yenileme bağlantıları 3 dakika
                        boyunca geçerlidir.
                    </p>

                    <p>
                        Bu isteği siz yapmadıysanız e-postayı
                        dikkate almayabilirsiniz.
                    </p>
                ";

                // E-postayı gönder.
                $gonderildi = mailGonder(
                    $eposta,
                    "Restoran QR - Şifre Sıfırlama",
                    $mail_icerik
                );

                if (!$gonderildi) {

                    error_log(
                        "Şifre sıfırlama e-postası gönderilemedi."
                    );
                }
            }

            // Hesap bulunsun veya bulunmasın aynı mesaj gösterilir.
            $mesaj = "
                Eğer bu e-posta adresiyle eşleşen bir hesap varsa
                şifre sıfırlama bağlantısı e-posta adresine gönderilmiştir.
            ";

        } catch (Exception $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            error_log(
                "Şifre sıfırlama hatası: " . $e->getMessage()
            );

            $hata = "İşlem sırasında bir hata oluştu. Lütfen tekrar deneyin.";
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
            padding: 20px;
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

        input {
            width: 100%;
            padding: 12px;
            margin-bottom: 18px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 15px;
        }

        input:focus {
            outline: none;
            border-color: #702b35;
            box-shadow: 0 0 0 3px rgba(112,43,53,0.08);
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

        .mesaj,
        .hata {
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
            Kayıtlı e-posta adresinizi girin.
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

            <label for="eposta">E-posta Adresi</label>

            <input
                type="email"
                id="eposta"
                name="eposta"
                placeholder="E-posta adresinizi girin"
                value="<?= htmlspecialchars($_POST["eposta"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                autocomplete="email"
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