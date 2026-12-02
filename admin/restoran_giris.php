
<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";
require_once __DIR__ . "/../config/islem_kaydet.php";

$hata = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $kullanici_adi = trim($_POST["kullanici_adi"] ?? "");
    $sifre = $_POST["sifre"] ?? "";

    if ($kullanici_adi === "" || $sifre === "") {

        $hata = "Kullanıcı adı ve şifre boş bırakılamaz.";

    } else {

        $sorgu = $db->prepare(
            "SELECT id, restoran_id, kullanici_adi, sifre, eposta_dogrulandi, onay_durumu
             FROM restoran_sahipleri
             WHERE kullanici_adi = ?
             LIMIT 1"
        );

        $sorgu->execute([$kullanici_adi]);
        $sahip = $sorgu->fetch(PDO::FETCH_ASSOC);

        if (!$sahip || !password_verify($sifre, $sahip["sifre"])) {

            $hata = "Kullanıcı adı veya şifre hatalı.";

        } elseif ($sahip["onay_durumu"] !== "onaylandi") {

            $hata = "Hesabınız henüz yönetici tarafından onaylanmadı.";

        } elseif ((int)$sahip["eposta_dogrulandi"] !== 1) {

            $hata = "E-posta doğrulamanız henüz tamamlanmadı.";

        } else {

            session_regenerate_id(true);

            $_SESSION["restoran_sahibi_id"] = (int)$sahip["id"];
            $_SESSION["restoran_id"] = (int)$sahip["restoran_id"];
            $_SESSION["restoran_kullanici"] = $sahip["kullanici_adi"];

            islemKaydet(
                $db,
                "Giriş",
                "Restoran sahibi giriş yaptı."
            );

            header("Location: restoran_paneli.php");
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Restoran Sahibi Girişi</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, sans-serif;
            background:
                radial-gradient(circle at 15% 20%, rgba(196,154,88,0.12), transparent 30%),
                radial-gradient(circle at 85% 80%, rgba(128,0,32,0.12), transparent 30%),
                #f4eee8;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .giris-kutusu {
            width: 100%;
            max-width: 390px;
            background: #fff;
            padding: 35px 32px;
            border-radius: 12px;
            border-top: 5px solid #c49a58;
            box-shadow: 0 8px 25px rgba(70,0,20,0.13);
        }

        .logo {
            width: 58px;
            height: 58px;
            margin: 0 auto 16px;
            border-radius: 50%;
            background: #650017;
            color: #c49a58;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 27px;
        }

        h1 {
            text-align: center;
            color: #650017;
            margin: 0 0 8px;
            font-size: 23px;
        }

        .alt-baslik {
            text-align: center;
            color: #777;
            font-size: 13px;
            margin-bottom: 28px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #4a2630;
            font-weight: bold;
            font-size: 14px;
        }

        input {
            width: 100%;
            padding: 13px;
            margin-bottom: 20px;
            border: 1px solid #ddd2ca;
            border-radius: 7px;
            font-size: 14px;
            outline: none;
            background: #fffdfa;
            transition: 0.2s;
        }

        input:focus {
            border-color: #8b001e;
            box-shadow: 0 0 0 3px rgba(139,0,30,0.08);
        }

        /* Şifre alanı */
        .sifre-alani {
            position: relative;
            width: 100%;
            margin-bottom: 20px;
        }

        .sifre-alani input {
            padding-right: 45px;
            margin-bottom: 0;
        }

        /* Şifre göster/gizle simgesi */
        .sifre-goster {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            width: 30px;
            height: 30px;
            padding: 0;
            margin: 0;
            background: transparent;
            border: none;
            color: #800020;
            cursor: pointer;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .sifre-goster:hover {
            background: transparent;
            filter: none;
            transform: translateY(-50%);
            color: #c49a58;
        }

        .sifre-goster svg {
            width: 21px;
            height: 21px;
        }

        button,
        .kayit-linki {
            display: block;
            width: 100%;
            padding: 13px;
            border-radius: 7px;
            text-align: center;
            font-size: 15px;
            text-decoration: none;
            cursor: pointer;
            transition: 0.2s;
        }

        button[type="submit"] {
            background: linear-gradient(120deg, #590014, #8b001e, #650017);
            color: white;
            border: none;
            font-weight: bold;
        }

        button[type="submit"]:hover {
            filter: brightness(1.12);
            transform: translateY(-1px);
        }

        .sifremi-unuttum {
            display: block;
            text-align: center;
            margin-top: 17px;
            color: #800020;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
        }

        .sifremi-unuttum:hover {
            color: #c49a58;
            text-decoration: underline;
        }

        .kayit-linki {
            margin-top: 12px;
            color: #650017;
            border: 1px solid #c49a58;
            background: #fffdfa;
            font-size: 14px;
        }

        .kayit-linki:hover {
            background: #f8f0e5;
        }

        .hata {
            background: #fff0f0;
            color: #a00020;
            border: 1px solid #f2caca;
            padding: 11px;
            margin-bottom: 20px;
            border-radius: 7px;
            text-align: center;
            font-size: 13px;
        }

        .alt-bilgi {
            text-align: center;
            color: #999;
            font-size: 11px;
            margin-top: 24px;
        }

        @media (max-width: 480px) {
            .giris-kutusu {
                padding: 28px 22px;
            }
        }
    </style>
</head>

<body>

    <div class="giris-kutusu">

        <div class="logo">♨</div>

        <h1>Restoran Sahibi Girişi</h1>

        <div class="alt-baslik">
            Restoran yönetim panelinize giriş yapın
        </div>

        <?php if ($hata !== ""): ?>
            <div class="hata">
                <?= htmlspecialchars($hata, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <label for="kullanici_adi">Kullanıcı Adı</label>

            <input
                type="text"
                id="kullanici_adi"
                name="kullanici_adi"
                placeholder="Kullanıcı adınızı girin"
                value="<?= htmlspecialchars($_POST["kullanici_adi"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                autocomplete="username"
                required
            >

            <label for="sifre">Şifre</label>

            <div class="sifre-alani">

                <input
                    type="password"
                    id="sifre"
                    name="sifre"
                    placeholder="Şifrenizi girin"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="sifre-goster"
                    id="sifreGoster"
                    aria-label="Şifreyi göster"
                    title="Şifreyi göster"
                >

                    <!-- Açık göz simgesi -->
                    <svg
                        id="gozAcik"
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>

                    <!-- Kapalı göz simgesi -->
                    <svg
                        id="gozKapali"
                        xmlns="http://www.w3.org/2000/svg"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        style="display:none;"
                    >
                        <path d="M3 3l18 18"/>
                        <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
                        <path d="M9.9 5.2A11 11 0 0 1 12 5c6.5 0 10 7 10 7a13 13 0 0 1-3.1 3.8"/>
                        <path d="M6.6 6.6C3.7 8.3 2 12 2 12s3.5 7 10 7c1 0 2-.2 2.9-.5"/>
                    </svg>

                </button>

            </div>

            <button type="submit">Giriş Yap</button>

        </form>

        <a href="sifremi_unuttum.php?kaynak=restoran" class="sifremi-unuttum">
            Şifremi Unuttum?
        </a>

        <a class="kayit-linki" href="kayit.php">
            + Restoran Kaydı Oluştur
        </a>

        <div class="alt-bilgi">
            QR Menü Yönetim Sistemi
        </div>

    </div>

    <script>
        const sifreInput = document.getElementById("sifre");
        const sifreGoster = document.getElementById("sifreGoster");
        const gozAcik = document.getElementById("gozAcik");
        const gozKapali = document.getElementById("gozKapali");

        sifreGoster.addEventListener("click", function () {

            if (sifreInput.type === "password") {

                sifreInput.type = "text";

                gozAcik.style.display = "none";
                gozKapali.style.display = "block";

                sifreGoster.setAttribute("aria-label", "Şifreyi gizle");
                sifreGoster.setAttribute("title", "Şifreyi gizle");

            } else {

                sifreInput.type = "password";

                gozAcik.style.display = "block";
                gozKapali.style.display = "none";

                sifreGoster.setAttribute("aria-label", "Şifreyi göster");
                sifreGoster.setAttribute("title", "Şifreyi göster");

            }

        });
    </script>

</body>
</html>
