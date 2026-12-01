<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";
require_once __DIR__ . "/../config/islem_kaydet.php";

// RESTORAN GİRİŞ KONTROLÜ
if (
    !isset($_SESSION["restoran_sahibi_id"]) ||
    !isset($_SESSION["restoran_id"])
) {
    header("Location: restoran_giris.php");
    exit;
}

$restoran_id = (int) $_SESSION["restoran_id"];

// CSRF TOKEN
if (!isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

$hata = "";
$basari = "";

// KATEGORİ ID
$kategori_id = isset($_GET["id"]) ? (int) $_GET["id"] : 0;

if ($kategori_id <= 0) {
    die("Geçersiz kategori.");
}

// KATEGORİYİ KONTROL ET
$stmt = $db->prepare("
    SELECT *
    FROM kategoriler
    WHERE id = ? AND restoran_id = ?
");
$stmt->execute([$kategori_id, $restoran_id]);
$kategori = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$kategori) {
    die("Kategori bulunamadı veya bu kategoriye erişim yetkiniz yok.");
}

// GÖRSEL HAVUZUNU GETİR
$gorseller = [];

try {
    $stmt = $db->prepare("
        SELECT id, gorsel_adi, dosya_yolu
        FROM gorseller
        WHERE kaynak_tipi = 'dosya'
        ORDER BY id DESC
    ");
    $stmt->execute();
    $gorseller = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $hata = "Görsel havuzu yüklenirken bir hata oluştu.";
}

// FORM İŞLEMLERİ
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF KONTROLÜ
    if (
        !isset($_POST["csrf_token"]) ||
        !is_string($_POST["csrf_token"]) ||
        !hash_equals($csrf_token, $_POST["csrf_token"])
    ) {
        $hata = "Güvenlik doğrulaması başarısız oldu. Sayfayı yenileyip tekrar deneyin.";

    } else {

        // ÜRÜN SİLME
        if (isset($_POST["urun_sil_id"])) {

            $sil_id = (int) $_POST["urun_sil_id"];

            try {

                // Silinecek ürünün adını kontrol et
                $kontrol = $db->prepare("
                    SELECT urun_adi
                    FROM urunler
                    WHERE id = ?
                    AND kategori_id = ?
                    AND restoran_id = ?
                ");

                $kontrol->execute([
                    $sil_id,
                    $kategori_id,
                    $restoran_id
                ]);

                $silinen_urun = $kontrol->fetch(PDO::FETCH_ASSOC);

                if (!$silinen_urun) {

                    $hata = "Ürün bulunamadı veya silme yetkiniz yok.";

                } else {

                    $stmt = $db->prepare("
                        DELETE FROM urunler
                        WHERE id = ?
                        AND kategori_id = ?
                        AND restoran_id = ?
                    ");

                    $stmt->execute([
                        $sil_id,
                        $kategori_id,
                        $restoran_id
                    ]);

                    if ($stmt->rowCount() > 0) {

                        islemKaydet(
                            $db,
                            "Ürün Silme",
                            "'" . $silinen_urun["urun_adi"] . "' ürünü silindi."
                        );

                        header("Location: kategori_urunleri.php?id=" . $kategori_id . "&silindi=1");
                        exit;

                    } else {

                        $hata = "Ürün silinemedi.";
                    }
                }

            } catch (PDOException $e) {

                $hata = "Ürün silinemedi. Bu ürün başka bir kayıtta kullanılıyor olabilir.";
            }

        // ÜRÜN EKLEME
        } else {

            $urun_adi = trim($_POST["urun_adi"] ?? "");
            $aciklama = trim($_POST["aciklama"] ?? "");
            $fiyat = str_replace(",", ".", trim($_POST["fiyat"] ?? ""));

            $gorsel_id = !empty($_POST["gorsel_id"])
                ? (int) $_POST["gorsel_id"]
                : null;

            if ($urun_adi === "") {

                $hata = "Ürün adı boş bırakılamaz.";

            } elseif ($fiyat === "" || !is_numeric($fiyat) || (float)$fiyat < 0) {

                $hata = "Geçerli bir ürün fiyatı girin.";

            } else {

                $fotograf = null;

                // SEÇİLEN GÖRSELİ HAVUZDAN BUL
                if ($gorsel_id !== null) {

                    $stmt = $db->prepare("
                        SELECT dosya_yolu
                        FROM gorseller
                        WHERE id = ? AND kaynak_tipi = 'dosya'
                    ");

                    $stmt->execute([$gorsel_id]);

                    $secilen_gorsel = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$secilen_gorsel) {

                        $hata = "Seçilen fotoğraf görsel havuzunda bulunamadı.";

                    } else {

                        $fotograf = $secilen_gorsel["dosya_yolu"];
                    }
                }

                // ÜRÜNÜ KAYDET
                if ($hata === "") {

                    try {

                        $stmt = $db->prepare("
                            INSERT INTO urunler
                            (
                                kategori_id,
                                urun_adi,
                                aciklama,
                                fiyat,
                                fotograf,
                                aktif,
                                restoran_id
                            )
                            VALUES (?, ?, ?, ?, ?, 1, ?)
                        ");

                        $stmt->execute([
                            $kategori_id,
                            $urun_adi,
                            $aciklama,
                            (float)$fiyat,
                            $fotograf,
                            $restoran_id
                        ]);

                        // ÜRÜN EKLEME LOG KAYDI
                        islemKaydet(
                            $db,
                            "Ürün Ekleme",
                            "'" . $urun_adi . "' ürünü " .
                            number_format((float)$fiyat, 2, ",", ".") .
                            " TL fiyatıyla eklendi."
                        );

                        header("Location: kategori_urunleri.php?id=" . $kategori_id . "&eklendi=1");
                        exit;

                    } catch (PDOException $e) {

                        $hata = "Ürün eklenirken bir hata oluştu.";
                    }
                }
            }
        }
    }
}

// BAŞARI MESAJLARI
if (isset($_GET["eklendi"])) {
    $basari = "Ürün başarıyla eklendi.";
}

if (isset($_GET["silindi"])) {
    $basari = "Ürün başarıyla silindi.";
}

// KATEGORİ ÜRÜNLERİNİ GETİR
$stmt = $db->prepare("
    SELECT *
    FROM urunler
    WHERE kategori_id = ?
    AND restoran_id = ?
    ORDER BY id DESC
");

$stmt->execute([$kategori_id, $restoran_id]);

$urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);

// FOTOĞRAF YOLUNU DÜZENLE
function fotografYolu($yol) {

    if (!$yol) {
        return "";
    }

    $yol = str_replace("\\", "/", $yol);
    $yol = ltrim($yol, "/");

    if (strpos($yol, "uploads/") === 0) {
        return "../" . $yol;
    }

    return "../uploads/gorseller/" . $yol;
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($kategori["kategori_adi"]) ?> - Ürün Yönetimi</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f8f4f0;
            color: #382421;
            padding: 30px;
        }

        .container {
            max-width: 1100px;
            margin: auto;
        }

        .ust-alan {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        h1 {
            color: #702f35;
            margin-bottom: 8px;
        }

        .geri {
            display: inline-block;
            padding: 11px 18px;
            background: #702f35;
            color: white;
            text-decoration: none;
            border-radius: 8px;
        }

        .kart {
            background: white;
            padding: 25px;
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
            margin-bottom: 25px;
        }

        h2 {
            color: #702f35;
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        input[type="text"],
        input[type="number"],
        textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd0c9;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 15px;
        }

        textarea {
            resize: vertical;
            min-height: 90px;
        }

        .gorsel-aciklama {
            color: #786b66;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .gorsel-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .gorsel-kart {
            border: 2px solid #eee2dc;
            border-radius: 10px;
            padding: 8px;
            cursor: pointer;
            transition: 0.2s;
        }

        .gorsel-kart:has(input:checked) {
            border-color: #702f35;
            background: #fff8f5;
        }

        .gorsel-kart img {
            width: 100%;
            height: 115px;
            object-fit: cover;
            border-radius: 7px;
            display: block;
        }

        .gorsel-kart input {
            margin: 10px 5px 5px 0;
        }

        .gorsel-adi {
            font-size: 12px;
            overflow-wrap: anywhere;
            color: #594742;
        }

        .fotografsiz {
            display: inline-block;
            padding: 12px 16px;
            background: #f5efeb;
            border-radius: 8px;
            margin-bottom: 18px;
            cursor: pointer;
        }

        button {
            border: none;
            cursor: pointer;
            padding: 12px 20px;
            border-radius: 8px;
            font-size: 15px;
        }

        .ekle-btn {
            background: #702f35;
            color: white;
        }

        .ekle-btn:hover {
            background: #542126;
        }

        .urun-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 18px;
        }

        .urun-kart {
            border: 1px solid #eee2dc;
            border-radius: 11px;
            overflow: hidden;
            background: white;
        }

        .urun-kart img {
            width: 100%;
            height: 165px;
            object-fit: cover;
        }

        .urun-bilgi {
            padding: 15px;
        }

        .urun-bilgi h3 {
            color: #702f35;
            margin-bottom: 8px;
        }

        .urun-bilgi p {
            color: #786b66;
            font-size: 14px;
            margin-bottom: 10px;
            overflow-wrap: anywhere;
        }

        .fiyat {
            font-weight: bold;
            font-size: 18px;
            margin-bottom: 12px;
        }

        .islemler {
            display: flex;
            gap: 8px;
        }

        .duzenle {
            display: inline-block;
            padding: 9px 12px;
            background: #eee5df;
            color: #542126;
            text-decoration: none;
            border-radius: 7px;
            font-size: 13px;
        }

        .sil-btn {
            background: #a33b3b;
            color: white;
            padding: 9px 12px;
            font-size: 13px;
        }

        .mesaj {
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .basari {
            background: #e5f4e8;
            color: #276738;
        }

        .hata {
            background: #fbe8e6;
            color: #9b2929;
        }

        .bos {
            color: #786b66;
            padding: 15px 0;
        }

        @media(max-width: 600px) {
            body {
                padding: 15px;
            }

            .kart {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="ust-alan">
        <div>
            <h1><?= htmlspecialchars($kategori["kategori_adi"]) ?></h1>
            <p>Bu kategoriye ait ürünleri yönetebilirsiniz.</p>
        </div>

        <a href="urunler.php" class="geri">← Kategorilere Dön</a>
    </div>

    <?php if ($basari): ?>
        <div class="mesaj basari">
            <?= htmlspecialchars($basari) ?>
        </div>
    <?php endif; ?>

    <?php if ($hata): ?>
        <div class="mesaj hata">
            <?= htmlspecialchars($hata) ?>
        </div>
    <?php endif; ?>

    <div class="kart">

        <h2>Yeni Ürün Ekle</h2>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($csrf_token) ?>">

            <label>Ürün Adı</label>
            <input type="text" name="urun_adi"
                   placeholder="Örneğin: Mercimek Çorbası" required>

            <label>Ürün Açıklaması</label>
            <textarea name="aciklama"
                      placeholder="Ürün hakkında kısa bir açıklama yazın..."></textarea>

            <label>Ürün Fiyatı (₺)</label>
            <input type="number" name="fiyat"
                   min="0" step="0.01"
                   placeholder="Örneğin: 120" required>

            <label>Ürün Fotoğrafı</label>

            <p class="gorsel-aciklama">
                Ürün fotoğrafını yalnızca Görsel Havuzu'ndan seçebilirsiniz.
                Fotoğraf seçmek zorunlu değildir.
            </p>

            <label class="fotografsiz">
                <input type="radio" name="gorsel_id" value="" checked>
                Fotoğrafsız
            </label>

            <?php if (!empty($gorseller)): ?>

                <div class="gorsel-grid">

                    <?php foreach ($gorseller as $gorsel): ?>

                        <label class="gorsel-kart">

                            <img
                                src="<?= htmlspecialchars(fotografYolu($gorsel["dosya_yolu"])) ?>"
                                alt="<?= htmlspecialchars($gorsel["gorsel_adi"]) ?>"
                            >

                            <input
                                type="radio"
                                name="gorsel_id"
                                value="<?= (int)$gorsel["id"] ?>"
                            >

                            <span class="gorsel-adi">
                                <?= htmlspecialchars($gorsel["gorsel_adi"]) ?>
                            </span>

                        </label>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <p class="bos">
                    Görsel Havuzu'nda henüz yüklenmiş fotoğraf bulunmuyor.
                </p>

                <a href="gorsel_havuzu.php" class="duzenle">
                    Görsel Havuzuna Git
                </a>

            <?php endif; ?>

            <br><br>

            <button type="submit" class="ekle-btn">
                Ürünü Kaydet
            </button>

        </form>

    </div>

    <div class="kart">

        <h2>Mevcut Ürünler</h2>

        <?php if (count($urunler) > 0): ?>

            <div class="urun-grid">

                <?php foreach ($urunler as $urun): ?>

                    <div class="urun-kart">

                        <?php if (!empty($urun["fotograf"]) && strpos($urun["fotograf"], "http") !== 0): ?>

                            <img
                                src="<?= htmlspecialchars(fotografYolu($urun["fotograf"])) ?>"
                                alt="<?= htmlspecialchars($urun["urun_adi"]) ?>"
                            >

                        <?php else: ?>

                            <div style="height:165px; display:flex; align-items:center; justify-content:center; background:#f5efeb; color:#9b8981;">
                                Fotoğraf yok
                            </div>

                        <?php endif; ?>

                        <div class="urun-bilgi">

                            <h3><?= htmlspecialchars($urun["urun_adi"]) ?></h3>

                            <p>
                                <?= htmlspecialchars($urun["aciklama"] ?? "") ?>
                            </p>

                            <div class="fiyat">
                                <?= number_format((float)$urun["fiyat"], 2, ",", ".") ?> ₺
                            </div>

                            <div class="islemler">

                                <a
                                    href="urun_duzenle.php?id=<?= (int)$urun["id"] ?>"
                                    class="duzenle"
                                >
                                    Düzenle
                                </a>

                                <form method="POST"
                                      onsubmit="return confirm('Bu ürünü silmek istediğinize emin misiniz?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($csrf_token) ?>">

                                    <input type="hidden" name="urun_sil_id"
                                           value="<?= (int)$urun["id"] ?>">

                                    <button type="submit" class="sil-btn">
                                        Sil
                                    </button>

                                </form>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <p class="bos">Bu kategoride henüz ürün bulunmuyor.</p>

        <?php endif; ?>

    </div>

</div>

</body>
</html>