<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";
require_once __DIR__ . "/../config/islem_kaydet.php";

// RESTORAN GİRİŞ KONTROLÜ
if (!isset($_SESSION["restoran_sahibi_id"], $_SESSION["restoran_id"])) {
    header("Location: restoran_giris.php");
    exit;
}

// CSRF TOKEN
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// ÜRÜN ID
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    exit("Geçersiz ürün. <a href='urunler.php'>Geri dön</a>");
}

// ÜRÜNÜ GETİR
$sorgu = $db->prepare("
    SELECT id, kategori_id, urun_adi, aciklama, fiyat, fotograf
    FROM urunler
    WHERE id = ? AND restoran_id = ?
");

$sorgu->execute([
    $id,
    $_SESSION["restoran_id"]
]);

$urun = $sorgu->fetch(PDO::FETCH_ASSOC);

if (!$urun) {
    exit("Ürün bulunamadı.");
}

// FORM DEĞERLERİ
$hata = "";

$urun_adi = $urun["urun_adi"];
$aciklama = $urun["aciklama"] ?? "";
$fiyat_girdi = (string)$urun["fiyat"];
$fotograf = $urun["fotograf"] ?? "";

// GÖRSEL HAVUZUNU GETİR
$gorselSorgu = $db->prepare("
    SELECT id, gorsel_adi, dosya_yolu
    FROM gorseller
    WHERE kaynak_tipi = 'dosya'
    ORDER BY id DESC
");

$gorselSorgu->execute();
$gorseller = $gorselSorgu->fetchAll(PDO::FETCH_ASSOC);

// MEVCUT FOTOĞRAFIN HAVUZDAKİ ID'SİNİ BUL
$secili_gorsel_id = "";

foreach ($gorseller as $gorsel) {
    if ($gorsel["dosya_yolu"] === $fotograf) {
        $secili_gorsel_id = (string)$gorsel["id"];
        break;
    }
}

// İLK AÇILIŞTA SEÇİM
if ($secili_gorsel_id !== "") {
    $fotograf_secimi = "id:" . $secili_gorsel_id;
} elseif ($fotograf !== "") {
    $fotograf_secimi = "mevcut";
} else {
    $fotograf_secimi = "yok";
}

// ÜRÜN GÜNCELLEME
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {

        $hata = "Güvenlik doğrulaması başarısız. Sayfayı yenileyin.";

    } else {

        $urun_adi = trim($_POST["urun_adi"] ?? "");
        $aciklama = trim($_POST["aciklama"] ?? "");
        $fiyat_girdi = str_replace(",", ".", trim($_POST["fiyat"] ?? ""));
        $fotograf_secimi = $_POST["fotograf_secimi"] ?? "";

        if ($urun_adi === "") {

            $hata = "Ürün adı boş bırakılamaz.";

        } elseif (
            $fiyat_girdi === "" ||
            !is_numeric($fiyat_girdi) ||
            !is_finite((float)$fiyat_girdi) ||
            (float)$fiyat_girdi < 0
        ) {

            $hata = "Geçerli bir fiyat gir.";

        } else {

            // VARSAYILAN OLARAK MEVCUT FOTOĞRAFI KORU
            $yeni_fotograf = $fotograf;

            if ($fotograf_secimi === "yok") {

                // FOTOĞRAFI KALDIR
                $yeni_fotograf = null;

            } elseif ($fotograf_secimi === "mevcut") {

                // MEVCUT FOTOĞRAF DEĞİŞMEDEN KALIR
                $yeni_fotograf = $fotograf;

            } elseif (strpos((string)$fotograf_secimi, "id:") === 0) {

                $secilen_id = substr($fotograf_secimi, 3);

                if (
                    !ctype_digit($secilen_id) ||
                    (int)$secilen_id < 1
                ) {

                    $hata = "Geçersiz görsel seçimi.";

                } else {

                    $gorselKontrol = $db->prepare("
                        SELECT dosya_yolu
                        FROM gorseller
                        WHERE id = ?
                        AND kaynak_tipi = 'dosya'
                    ");

                    $gorselKontrol->execute([
                        (int)$secilen_id
                    ]);

                    $bulunanGorsel = $gorselKontrol->fetch(PDO::FETCH_ASSOC);

                    if (!$bulunanGorsel) {

                        $hata = "Seçilen fotoğraf bulunamadı.";

                    } else {

                        $yeni_fotograf = $bulunanGorsel["dosya_yolu"];
                    }
                }

            } else {

                $hata = "Lütfen geçerli bir fotoğraf seçin.";
            }

            // VERİTABANINI GÜNCELLE
            if ($hata === "") {

                $guncelle = $db->prepare("
                    UPDATE urunler
                    SET urun_adi = ?,
                        aciklama = ?,
                        fiyat = ?,
                        fotograf = ?
                    WHERE id = ? AND restoran_id = ?
                ");

                $guncelle->execute([
                    $urun_adi,
                    $aciklama,
                    $fiyat_girdi,
                    $yeni_fotograf,
                    $id,
                    $_SESSION["restoran_id"]
                ]);

                // İŞLEM KAYDI
                islemKaydet(
                    $db,
                    "Ürün Güncelleme",
                    "'" . $urun_adi . "' ürünü güncellendi. Yeni fiyatı: " .
                    number_format((float)$fiyat_girdi, 2, ",", ".") .
                    " TL."
                );

                header(
                    "Location: kategori_urunleri.php?id=" .
                    (int)$urun["kategori_id"]
                );

                exit;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="tr">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Ürün Güncelle</title>

<style>

* {
    box-sizing: border-box;
}

:root {
    --bordo: #800020;
    --bordo-koyu: #590014;
    --bordo-acik: #a0002a;
    --altin: #c49a58;
    --krem: #f4eee8;
    --metin: #352b2b;
    --soluk: #786d68;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: var(--krem);
    color: var(--metin);
}

header {
    padding: 30px 6%;
    color: white;
    background:
        radial-gradient(circle at 90% 20%, rgba(196,154,88,.16), transparent 25%),
        linear-gradient(120deg, #590014, #8b001e, #650017);
    border-bottom: 4px solid var(--altin);
}

.header-icerik {
    max-width: 750px;
    margin: auto;
}

.ust-etiket {
    display: inline-block;
    color: var(--altin);
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 2px;
    margin-bottom: 10px;
}

header h1 {
    margin: 0 0 12px;
    font-size: 29px;
}

header a {
    color: white;
    text-decoration: none;
    font-weight: bold;
    font-size: 14px;
}

header a:hover {
    color: var(--altin);
}

main {
    max-width: 750px;
    margin: 35px auto;
    padding: 0 18px;
}

.kutu {
    background: white;
    padding: 28px;
    border-radius: 13px;
    border-top: 4px solid var(--bordo);
    box-shadow: 0 5px 20px rgba(65,25,25,.07);
}

.kutu h2 {
    color: var(--bordo);
    margin: 0 0 23px;
    font-size: 21px;
}

label {
    display: block;
    margin: 17px 0 7px;
    font-size: 14px;
    font-weight: bold;
    color: #493b38;
}

input,
textarea {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #ded5cf;
    border-radius: 7px;
    background: #fffdfa;
    font: inherit;
    color: var(--metin);
    outline: none;
    transition: .2s;
}

input:focus,
textarea:focus {
    border-color: var(--altin);
    box-shadow: 0 0 0 3px rgba(196,154,88,.13);
}

textarea {
    min-height: 100px;
    resize: vertical;
}

.fotograf-baslik {
    margin-top: 30px;
    color: var(--bordo);
    font-size: 18px;
}

.gorsel-bilgi {
    color: var(--soluk);
    font-size: 14px;
    line-height: 1.6;
}

.gorsel-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.gorsel-kart {
    position: relative;
    border: 2px solid #e5ddd5;
    border-radius: 10px;
    padding: 9px;
    cursor: pointer;
    transition: .2s;
    background: #fffdfa;
}

.gorsel-kart:hover {
    border-color: var(--altin);
}

.gorsel-kart.secili {
    border-color: var(--bordo);
    background: #fff8f5;
    box-shadow: 0 0 0 2px rgba(128,0,32,.08);
}

.gorsel-kart input {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 19px;
    height: 19px;
    accent-color: var(--bordo);
    z-index: 2;
}

.gorsel-kart img {
    width: 100%;
    height: 115px;
    object-fit: cover;
    border-radius: 6px;
}

.gorsel-kart span {
    display: block;
    margin-top: 8px;
    font-size: 12px;
    text-align: center;
    overflow-wrap: anywhere;
}

.fotograf-secim {
    padding: 14px 15px;
    border: 1px solid #eee2d3;
    background: #faf6f0;
    border-radius: 8px;
    margin-top: 15px;
}

.fotograf-secim label {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
    cursor: pointer;
}

.fotograf-secim input {
    width: 18px;
    height: 18px;
    flex-shrink: 0;
    accent-color: var(--bordo);
}

.bilgi-kutusu {
    padding: 13px 15px;
    border-radius: 7px;
    color: #75551f;
    background: #fff8e9;
    border-left: 4px solid var(--altin);
    font-size: 13px;
    line-height: 1.6;
    margin-top: 15px;
}

.hata {
    padding: 13px 15px;
    border-radius: 7px;
    color: #a00020;
    background: #fff0f0;
    border-left: 4px solid var(--bordo);
    font-weight: bold;
    margin-bottom: 18px;
}

.kaydet-btn {
    width: 100%;
    padding: 14px;
    margin-top: 25px;
    border: none;
    border-radius: 7px;
    color: white;
    background: linear-gradient(120deg, var(--bordo), var(--bordo-koyu));
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
    transition: .2s;
}

.kaydet-btn:hover {
    background: var(--bordo-acik);
    box-shadow: 0 5px 14px rgba(128,0,32,.2);
    transform: translateY(-1px);
}

.alt-link {
    display: inline-block;
    margin-top: 22px;
    color: var(--bordo);
    text-decoration: none;
    font-weight: bold;
    font-size: 14px;
}

.alt-link:hover {
    color: var(--bordo-acik);
    text-decoration: underline;
}

@media (max-width: 600px) {

    header {
        padding: 25px 20px;
    }

    header h1 {
        font-size: 24px;
    }

    main {
        margin: 20px auto;
        padding: 0 12px;
    }

    .kutu {
        padding: 20px 16px;
    }

    .gorsel-grid {
        grid-template-columns: repeat(2, 1fr);
    }

}

</style>

</head>

<body>

<header>

    <div class="header-icerik">

        <span class="ust-etiket">ÜRÜN YÖNETİMİ</span>

        <h1>Ürün Güncelle</h1>

        <a href="kategori_urunleri.php?id=<?= (int)$urun["kategori_id"] ?>">
            ← Ürün listesine dön
        </a>

    </div>

</header>

<main>

<section class="kutu">

    <h2>Ürün Bilgilerini Düzenle</h2>

    <?php if ($hata !== ""): ?>

        <p class="hata">
            <?= htmlspecialchars($hata, ENT_QUOTES, "UTF-8") ?>
        </p>

    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
        >

        <label for="urun_adi">Ürün adı</label>

        <input
            id="urun_adi"
            name="urun_adi"
            maxlength="150"
            required
            value="<?= htmlspecialchars($urun_adi, ENT_QUOTES, "UTF-8") ?>"
        >

        <label for="fiyat">Fiyat (TL)</label>

        <input
            id="fiyat"
            name="fiyat"
            type="number"
            min="0"
            step="0.01"
            required
            value="<?= htmlspecialchars($fiyat_girdi, ENT_QUOTES, "UTF-8") ?>"
        >

        <label for="aciklama">Açıklama</label>

        <textarea
            id="aciklama"
            name="aciklama"
        ><?= htmlspecialchars($aciklama, ENT_QUOTES, "UTF-8") ?></textarea>

        <h3 class="fotograf-baslik">Ürün Fotoğrafı</h3>

        <p class="gorsel-bilgi">
            Ürünün fotoğrafını Görsel Havuzu'na yüklediysen
            aşağıdan seçebilirsin.
        </p>

        <?php if ($fotograf !== ""): ?>

            <div class="fotograf-secim">

                <label>
                    <input
                        type="radio"
                        name="fotograf_secimi"
                        value="mevcut"
                        <?= $fotograf_secimi === "mevcut" ? "checked" : "" ?>
                    >

                    Mevcut fotoğrafı koru
                </label>

            </div>

        <?php endif; ?>

        <div class="fotograf-secim">

            <label>
                <input
                    type="radio"
                    name="fotograf_secimi"
                    value="yok"
                    <?= $fotograf_secimi === "yok" ? "checked" : "" ?>
                >

                Fotoğraf kullanma
            </label>

        </div>

        <?php if (count($gorseller) > 0): ?>

            <div class="gorsel-grid">

                <?php foreach ($gorseller as $gorsel): ?>

                    <?php
                    $gorsel_degeri = "id:" . $gorsel["id"];
                    ?>

                    <label class="gorsel-kart <?= $fotograf_secimi === $gorsel_degeri ? "secili" : "" ?>">

                        <input
                            type="radio"
                            name="fotograf_secimi"
                            value="<?= htmlspecialchars($gorsel_degeri, ENT_QUOTES, "UTF-8") ?>"
                            <?= $fotograf_secimi === $gorsel_degeri ? "checked" : "" ?>
                        >

                        <img
                            src="../<?= htmlspecialchars(ltrim($gorsel["dosya_yolu"], "/"), ENT_QUOTES, "UTF-8") ?>"
                            alt="<?= htmlspecialchars($gorsel["gorsel_adi"], ENT_QUOTES, "UTF-8") ?>"
                        >

                        <span>
                            <?= htmlspecialchars($gorsel["gorsel_adi"], ENT_QUOTES, "UTF-8") ?>
                        </span>

                    </label>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="bilgi-kutusu">
                Henüz Görsel Havuzu'na fotoğraf yüklenmemiş.
                Önce Görsel Havuzu bölümünden fotoğraf yükleyebilirsin.
            </div>

        <?php endif; ?>

        <button type="submit" class="kaydet-btn">
            Değişiklikleri Kaydet
        </button>

    </form>

    <a
        class="alt-link"
        href="kategori_urunleri.php?id=<?= (int)$urun["kategori_id"] ?>"
    >
        ← Ürün listesine dön
    </a>

</section>

</main>

<script>

document.addEventListener("DOMContentLoaded", function () {

    const secimler = document.querySelectorAll(
        'input[name="fotograf_secimi"]'
    );

    function secimiGuncelle() {

        document.querySelectorAll(".gorsel-kart").forEach(function (kart) {

            const radio = kart.querySelector('input[type="radio"]');

            kart.classList.toggle("secili", radio.checked);

        });
    }

    secimler.forEach(function (radio) {

        radio.addEventListener("change", secimiGuncelle);

    });

    secimiGuncelle();

});

</script>

</body>
</html>