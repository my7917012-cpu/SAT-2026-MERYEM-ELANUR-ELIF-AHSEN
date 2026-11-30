<?php
session_start();

require_once __DIR__ . '/../config/baglanti.php';

// ADMIN GİRİŞ KONTROLÜ
if (!isset($_SESSION['admin_id'])) {
    header('Location: giris.php');
    exit;
}

$mesaj = '';
$mesaj_tipi = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['csrf_token'];

// GÖRSEL KLASÖRÜ
$proje_koku = realpath(__DIR__ . DIRECTORY_SEPARATOR . '..');

if ($proje_koku === false) {
    $proje_koku = dirname(__DIR__);
}

$klasor = $proje_koku
    . DIRECTORY_SEPARATOR . 'uploads'
    . DIRECTORY_SEPARATOR . 'gorseller'
    . DIRECTORY_SEPARATOR;

$klasor_hazir = true;

if (!is_dir($klasor)) {

    if (
        !@mkdir($klasor, 0755, true) &&
        !is_dir($klasor)
    ) {
        $klasor_hazir = false;
    }
}

// FORM İŞLEMLERİ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $gelen_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($gelen_token) ||
        !hash_equals($_SESSION['csrf_token'], $gelen_token)
    ) {
        $mesaj = 'Güvenlik kontrolü başarısız. Sayfayı yenileyin.';
        $mesaj_tipi = 'hata';

    } else {

        $islem = $_POST['islem'] ?? '';

        // GÖRSEL YÜKLEME
        if ($islem === 'yukle') {

            if (!$klasor_hazir) {

                $mesaj = 'Görsel klasörü oluşturulamadı. Proje klasörünü kontrol edin.';
                $mesaj_tipi = 'hata';

            } elseif (
                !isset($_FILES['gorsel']) ||
                $_FILES['gorsel']['error'] !== UPLOAD_ERR_OK
            ) {
                $mesaj = 'Lütfen yüklemek için bir görsel seçin.';
                $mesaj_tipi = 'hata';

            } elseif ($_FILES['gorsel']['size'] > 5 * 1024 * 1024) {

                $mesaj = 'Görsel en fazla 5 MB olabilir.';
                $mesaj_tipi = 'hata';

            } else {

                $gecici_dosya = $_FILES['gorsel']['tmp_name'];
                $bilgi = @getimagesize($gecici_dosya);

                $izinli_turler = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                    'image/gif'  => 'gif'
                ];

                $mime = $bilgi['mime'] ?? '';

                if (
                    !$bilgi ||
                    !isset($izinli_turler[$mime]) ||
                    !is_uploaded_file($gecici_dosya)
                ) {
                    $mesaj = 'Yalnızca JPG, PNG, WEBP veya GIF yükleyebilirsiniz.';
                    $mesaj_tipi = 'hata';

                } else {

                    $uzanti = $izinli_turler[$mime];
                    $yeni_ad = bin2hex(random_bytes(16)) . '.' . $uzanti;

                    $hedef = $klasor . $yeni_ad;
                    $kayit_yolu = 'uploads/gorseller/' . $yeni_ad;

                    $gorsel_adi = trim(
                        pathinfo(
                            basename($_FILES['gorsel']['name']),
                            PATHINFO_FILENAME
                        )
                    );

                    if ($gorsel_adi === '') {
                        $gorsel_adi = 'Yeni görsel';
                    }

                    try {

                        if (move_uploaded_file($gecici_dosya, $hedef)) {

                            $sorgu = $db->prepare(
                                "INSERT INTO gorseller
                                (gorsel_adi, dosya_yolu, kaynak_tipi)
                                VALUES (?, ?, 'dosya')"
                            );

                            $sorgu->execute([
                                $gorsel_adi,
                                $kayit_yolu
                            ]);

                            header('Location: gorsel_havuzu.php?yuklendi=1');
                            exit;

                        } else {

                            $mesaj = 'Dosya klasöre kaydedilemedi.';
                            $mesaj_tipi = 'hata';
                        }

                    } catch (Throwable $e) {

                        if (is_file($hedef)) {
                            unlink($hedef);
                        }

                        $mesaj = 'Görsel kaydedilemedi. Veritabanını kontrol edin.';
                        $mesaj_tipi = 'hata';
                    }
                }
            }
        }

        // GÖRSEL SİLME
        elseif ($islem === 'sil') {

            $id = filter_input(
                INPUT_POST,
                'gorsel_id',
                FILTER_VALIDATE_INT
            );

            try {

                if (!$id || $id < 1) {
                    throw new RuntimeException('Geçersiz görsel.');
                }

                $sorgu = $db->prepare(
                    'SELECT dosya_yolu, kaynak_tipi
                     FROM gorseller
                     WHERE id = ?'
                );

                $sorgu->execute([$id]);
                $gorsel = $sorgu->fetch(PDO::FETCH_ASSOC);

                if (!$gorsel) {
                    throw new RuntimeException('Görsel bulunamadı.');
                }

                // ÜRÜNDE KULLANILIYOR MU?
                $kontrol = $db->prepare(
                    'SELECT COUNT(*)
                     FROM urunler
                     WHERE fotograf = ?'
                );

                $kontrol->execute([$gorsel['dosya_yolu']]);

                if ((int)$kontrol->fetchColumn() > 0) {

                    $mesaj = 'Bu görsel bir üründe kullanılıyor. Önce üründeki fotoğrafı değiştirin.';
                    $mesaj_tipi = 'hata';

                } else {

                    $sil = $db->prepare(
                        'DELETE FROM gorseller WHERE id = ?'
                    );

                    $sil->execute([$id]);

                    if (
                        $gorsel['kaynak_tipi'] === 'dosya' &&
                        strpos(
                            $gorsel['dosya_yolu'],
                            'uploads/gorseller/'
                        ) === 0
                    ) {

                        $dosya = $proje_koku
                            . DIRECTORY_SEPARATOR
                            . str_replace(
                                '/',
                                DIRECTORY_SEPARATOR,
                                $gorsel['dosya_yolu']
                            );

                        if (is_file($dosya)) {
                            unlink($dosya);
                        }
                    }

                    $mesaj = 'Görsel başarıyla silindi.';
                    $mesaj_tipi = 'basari';
                }

            } catch (Throwable $e) {

                $mesaj = 'Görsel silinemedi veya bulunamadı.';
                $mesaj_tipi = 'hata';
            }
        }
    }
}

// YÜKLEME BİLDİRİMİ
if (isset($_GET['yuklendi'])) {
    $mesaj = 'Görsel başarıyla yüklendi.';
    $mesaj_tipi = 'basari';
}

// ARAMA
$arama = trim($_GET['ara'] ?? '');

try {

    if ($arama !== '') {

        $sorgu = $db->prepare(
            'SELECT * FROM gorseller
             WHERE gorsel_adi LIKE ?
             ORDER BY id DESC'
        );

        $sorgu->execute(['%' . $arama . '%']);

    } else {

        $sorgu = $db->query(
            'SELECT * FROM gorseller ORDER BY id DESC'
        );
    }

    $gorseller = $sorgu->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $gorseller = [];
    $mesaj = 'Görseller listelenemedi. Veritabanını kontrol edin.';
    $mesaj_tipi = 'hata';
}

// YARDIMCI FONKSİYON
function h($deger) {
    return htmlspecialchars(
        (string)$deger,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Görsel Havuzu | Restoran QR</title>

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

        .sayfa {
            max-width: 1200px;
            margin: auto;
        }

        /* ÜST ALAN */

        .ust-alan {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 28px;
        }

        h1 {
            color: #702f35;
            font-size: 29px;
            margin-bottom: 8px;
        }

        .alt-yazi {
            color: #786b66;
            font-size: 14px;
        }

        .geri {
            display: inline-block;
            padding: 12px 18px;
            background: #702f35;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            transition: 0.2s;
        }

        .geri:hover {
            background: #542126;
        }

        /* KARTLAR */

        .kart {
            background: white;
            border-radius: 13px;
            padding: 25px;
            margin-bottom: 24px;
            box-shadow: 0 3px 13px rgba(0,0,0,0.05);
        }

        h2 {
            color: #702f35;
            font-size: 21px;
            margin-bottom: 18px;
        }

        /* YÜKLEME ALANI */

        .yukleme-alani {
            border: 2px dashed #d8c3bc;
            border-radius: 12px;
            padding: 35px 20px;
            text-align: center;
            background: #fffaf7;
        }

        .yukleme-simge {
            font-size: 42px;
            margin-bottom: 12px;
        }

        .yukleme-alani p {
            color: #786b66;
            margin-bottom: 18px;
            line-height: 1.6;
        }

        input[type="file"] {
            display: block;
            width: 100%;
            max-width: 450px;
            margin: 0 auto 18px;
            padding: 12px;
            border: 1px solid #e0d3cd;
            border-radius: 8px;
            background: white;
        }

        button {
            border: none;
            border-radius: 8px;
            padding: 12px 19px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
            transition: 0.2s;
        }

        .ekle {
            background: #702f35;
            color: white;
        }

        .ekle:hover {
            background: #542126;
        }

        .sil {
            background: #a33b3b;
            color: white;
        }

        .sil:hover {
            background: #852c2c;
        }

        /* BİLDİRİMLER */

        .mesaj {
            padding: 14px 17px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .basari {
            background: #e5f4e8;
            color: #276738;
        }

        .hata {
            background: #fbe8e6;
            color: #9b2929;
        }

        /* ARAMA */

        .arama {
            display: flex;
            gap: 10px;
            margin-bottom: 18px;
        }

        .arama input {
            flex: 1;
            min-width: 0;
            padding: 12px 14px;
            border: 1px solid #e0d3cd;
            border-radius: 8px;
            font-size: 14px;
        }

        .arama input:focus {
            outline: none;
            border-color: #702f35;
        }

        .toplam {
            color: #786b66;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .toplam strong {
            color: #702f35;
        }

        /* GÖRSEL GALERİSİ */

        .gorsel-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 20px;
        }

        .gorsel-kart {
            overflow: hidden;
            border: 1px solid #eee2dc;
            border-radius: 12px;
            background: white;
            transition: 0.2s;
        }

        .gorsel-kart:hover {
            transform: translateY(-4px);
            box-shadow: 0 6px 18px rgba(0,0,0,0.09);
        }

        .gorsel-kart img {
            display: block;
            width: 100%;
            height: 175px;
            object-fit: cover;
            background: #f5efeb;
        }

        .gorsel-bilgi {
            padding: 15px;
        }

        .gorsel-adi {
            color: #542126;
            font-weight: bold;
            font-size: 15px;
            overflow-wrap: anywhere;
            margin-bottom: 10px;
        }

        .etiket {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 6px;
            background: #f5efeb;
            color: #786b66;
            font-size: 12px;
            margin-bottom: 13px;
        }

        .sil-formu button {
            width: 100%;
        }

        .bos {
            text-align: center;
            padding: 35px 15px;
            color: #786b66;
            background: #fffaf7;
            border-radius: 10px;
            line-height: 1.7;
        }

        @media(max-width: 650px) {

            body {
                padding: 15px;
            }

            .kart {
                padding: 17px;
            }

            h1 {
                font-size: 24px;
            }

            .arama {
                flex-direction: column;
            }

            .arama button {
                width: 100%;
            }

            .gorsel-grid {
                grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
                gap: 12px;
            }

            .gorsel-kart img {
                height: 135px;
            }

        }

    </style>

</head>

<body>

<div class="sayfa">

    <div class="ust-alan">

        <div>
            <h1>Görsel Havuzu</h1>

            <p class="alt-yazi">
                Ürünlerinde kullanmak istediğin fotoğrafları buradan yükleyebilir ve yönetebilirsin.
            </p>
        </div>

        <a href="panel.php" class="geri">
            ← Admin Paneline Dön
        </a>

    </div>


    <?php if ($mesaj !== ''): ?>

        <div class="mesaj <?= h($mesaj_tipi) ?>">
            <?= h($mesaj) ?>
        </div>

    <?php endif; ?>


    <!-- GÖRSEL YÜKLEME -->

    <div class="kart">

        <h2>Yeni Görsel Yükle</h2>

        <div class="yukleme-alani">

            <div class="yukleme-simge">📷</div>

            <p>
                Bilgisayarından bir yemek fotoğrafı seçerek
                görsel havuzuna ekleyebilirsin.<br>
                Yalnızca JPG, PNG, WEBP ve GIF dosyaları kabul edilir.
            </p>

            <form method="POST" enctype="multipart/form-data">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($csrf_token) ?>"
                >

                <input
                    type="hidden"
                    name="islem"
                    value="yukle"
                >

                <input
                    type="file"
                    name="gorsel"
                    accept=".jpg,.jpeg,.png,.webp,.gif"
                    required
                >

                <button type="submit" class="ekle">
                    + Görseli Yükle
                </button>

            </form>

            <small style="display:block; margin-top:14px; color:#786b66;">
                Maksimum dosya boyutu: 5 MB
            </small>

        </div>

    </div>


    <!-- GÖRSEL LİSTESİ -->

    <div class="kart">

        <h2>Görsel Galerisi</h2>

        <form method="GET" class="arama">

            <input
                type="text"
                name="ara"
                placeholder="Görsel adına göre ara..."
                value="<?= h($arama) ?>"
            >

            <button type="submit" class="ekle">
                Ara
            </button>

        </form>

        <p class="toplam">
            Toplam bulunan görsel:
            <strong><?= count($gorseller) ?></strong>
        </p>


        <?php if (count($gorseller) > 0): ?>

            <div class="gorsel-grid">

                <?php foreach ($gorseller as $gorsel): ?>

                    <?php

                    $yol = $gorsel['dosya_yolu'];

                    if ($gorsel['kaynak_tipi'] === 'internet') {
                        $resim_adresi = $yol;
                    } else {
                        $resim_adresi = '../' . ltrim($yol, '/');
                    }

                    ?>

                    <div class="gorsel-kart">

                        <a
                            href="<?= h($resim_adresi) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >

                            <img
                                src="<?= h($resim_adresi) ?>"
                                alt="<?= h($gorsel['gorsel_adi']) ?>"
                                loading="lazy"
                            >

                        </a>

                        <div class="gorsel-bilgi">

                            <div class="gorsel-adi">
                                <?= h($gorsel['gorsel_adi']) ?>
                            </div>

                            <span class="etiket">

                                <?= $gorsel['kaynak_tipi'] === 'dosya'
                                    ? 'Bilgisayardan yüklendi'
                                    : 'Eski internet görseli' ?>

                            </span>

                            <form
                                method="POST"
                                class="sil-formu"
                                onsubmit="return confirm('Bu görseli silmek istediğinize emin misiniz?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= h($csrf_token) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="islem"
                                    value="sil"
                                >

                                <input
                                    type="hidden"
                                    name="gorsel_id"
                                    value="<?= (int)$gorsel['id'] ?>"
                                >

                                <button type="submit" class="sil">
                                    Görseli Sil
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="bos">
                Henüz görsel bulunmuyor.<br>
                Yukarıdaki alandan bilgisayarından fotoğraf yükleyebilirsin.
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>