<?php
session_start();

require_once __DIR__ . '/config/baglanti.php';

$hata = "";
$restoran_id = 0;
$restoran_adi = "Restoran Menüsü";

$kategoriler = [];
$kategoriUrunleri = [];
$menuler = [];
$menuUrunleri = [];

try {

    // QR bağlantısından restoran ID'sini al.
    $restoran_id = filter_input(
        INPUT_GET,
        "restoran_id",
        FILTER_VALIDATE_INT
    );

    if (!$restoran_id || $restoran_id < 1) {
        throw new InvalidArgumentException("Geçersiz restoran bilgisi.");
    }

    // Restoran bilgilerini getir.
    $restoranSorgu = $db->prepare("
        SELECT restoran_adi
        FROM restoranlar
        WHERE id = ?
        LIMIT 1
    ");

    $restoranSorgu->execute([$restoran_id]);

    $restoran = $restoranSorgu->fetch(PDO::FETCH_ASSOC);

    if (!$restoran) {
        throw new InvalidArgumentException("Restoran bulunamadı.");
    }

    $restoran_adi = $restoran["restoran_adi"];

    // Yalnızca bu restorana ait kategorileri getir.
    $kategoriSorgu = $db->prepare("
        SELECT id, kategori_adi
        FROM kategoriler
        WHERE restoran_id = ?
        ORDER BY kategori_adi ASC
    ");

    $kategoriSorgu->execute([$restoran_id]);

    $kategoriler = $kategoriSorgu->fetchAll(PDO::FETCH_ASSOC);

    // Her kategorinin yalnızca ilgili restorana ait aktif ürünlerini getir.
    $urunSorgu = $db->prepare("
        SELECT
            id,
            urun_adi,
            aciklama,
            fiyat,
            fotograf
        FROM urunler
        WHERE kategori_id = ?
          AND restoran_id = ?
          AND aktif = 1
        ORDER BY urun_adi ASC
    ");

    foreach ($kategoriler as $kategori) {

        $urunSorgu->execute([
            $kategori["id"],
            $restoran_id
        ]);

        $kategoriUrunleri[$kategori["id"]] =
            $urunSorgu->fetchAll(PDO::FETCH_ASSOC);
    }

    // Yalnızca seçilen restorana ait aktif özel menüleri getir.
    $menuSorgu = $db->prepare("
        SELECT *
        FROM ozel_menuler
        WHERE aktif = 1
          AND restoran_id = ?
        ORDER BY olusturma_tarihi DESC
    ");

    $menuSorgu->execute([$restoran_id]);

    $menuler = $menuSorgu->fetchAll(PDO::FETCH_ASSOC);

    // Özel menülerin ürünlerini getir.
    $ozelMenuUrunSorgu = $db->prepare("
        SELECT
            u.id,
            u.urun_adi,
            u.aciklama,
            u.fiyat,
            u.fotograf
        FROM ozel_menu_urunleri omu
        INNER JOIN urunler u
            ON u.id = omu.urun_id
        WHERE omu.menu_id = ?
          AND u.aktif = 1
          AND u.restoran_id = ?
        ORDER BY u.urun_adi ASC
    ");

    foreach ($menuler as $menu) {

        $ozelMenuUrunSorgu->execute([
            $menu["id"],
            $restoran_id
        ]);

        $menuUrunleri[$menu["id"]] =
            $ozelMenuUrunSorgu->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (InvalidArgumentException $e) {

    $hata = $e->getMessage();

} catch (PDOException $e) {

    error_log("Müşteri menüsü veritabanı hatası: " . $e->getMessage());

    $hata = "Menü yüklenirken bir hata oluştu. Lütfen daha sonra tekrar deneyin.";
}


// Fiyat biçimlendirme.
function tl($fiyat) {
    return number_format((float)$fiyat, 2, ',', '.') . ' TL';
}


// İndirimin geçerli olup olmadığını kontrol et.
function indirimAktifMi($menu) {

    $oran = (float)($menu["indirim_orani"] ?? 0);

    if ($oran <= 0) {
        return false;
    }

    $baslangic = $menu["indirim_baslangic"] ?? null;
    $bitis = $menu["indirim_bitis"] ?? null;

    if (empty($baslangic) && empty($bitis)) {
        return true;
    }

    if (empty($baslangic) || empty($bitis)) {
        return false;
    }

    $simdi = time();

    return $simdi >= strtotime($baslangic)
        && $simdi <= strtotime($bitis);
}


// Ürün görselinin adresini düzenle.
function fotografYolu($yol) {

    if (empty($yol)) {
        return "";
    }

    $yol = trim(str_replace("\\", "/", $yol));

    // İnternet üzerindeki görseller.
    if (filter_var($yol, FILTER_VALIDATE_URL)) {

        $scheme = strtolower(parse_url($yol, PHP_URL_SCHEME) ?? '');

        if (in_array($scheme, ["http", "https"], true)) {
            return $yol;
        }

        return "";
    }

    // Yerel görseller.
    $yol = ltrim($yol, "/");

    if (strpos($yol, "uploads/") === 0) {
        return $yol;
    }

    return "uploads/gorseller/" . $yol;
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($restoran_adi, ENT_QUOTES, 'UTF-8') ?> - Menü
    </title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4eee8;
            color: #333;
        }

        header {
            background: linear-gradient(120deg, #590014, #8b001e, #650017);
            color: white;
            padding: 25px 5%;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            border-bottom: 4px solid #c49a58;
            box-shadow: 0 5px 20px rgba(70,0,15,0.18);
        }

        header h1 {
            margin: 0;
            font-size: 29px;
            letter-spacing: 0.5px;
            overflow-wrap: anywhere;
        }

        header p {
            margin: 8px 0 0;
            color: #ead5bd;
            font-size: 14px;
        }

        .container {
            max-width: 1100px;
            margin: 30px auto;
            padding: 0 18px;
        }

        .sayfa-aciklama {
            margin-bottom: 25px;
            color: #76665d;
            line-height: 1.5;
        }

        .sayfa-aciklama h2 {
            color: #800020;
            font-size: 23px;
            margin: 0 0 7px;
        }

        .bolum-baslik {
            color: #650017;
            font-size: 22px;
            margin: 35px 0 17px;
            padding-bottom: 10px;
            border-bottom: 2px solid #c49a58;
        }

        .kategori-kart {
            background: white;
            padding: 20px;
            margin-bottom: 22px;
            border-radius: 11px;
            border-top: 4px solid #800020;
            box-shadow: 0 5px 18px rgba(75,20,30,0.08);
        }

        .kategori-baslik {
            color: #800020;
            font-size: 21px;
            margin: 0 0 17px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee1d7;
        }

        .urunler {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 13px;
        }

        .urun-kart {
            display: flex;
            gap: 13px;
            align-items: flex-start;
            padding: 12px;
            background: #faf6f1;
            border: 1px solid #eee1d7;
            border-radius: 8px;
            transition: 0.25s;
            min-width: 0;
        }

        .urun-kart:hover {
            border-color: #c49a58;
            box-shadow: 0 4px 12px rgba(75,20,30,0.08);
        }

        .urun-resim,
        .urun-resim-yok {
            width: 105px;
            height: 105px;
            flex-shrink: 0;
            object-fit: cover;
            border-radius: 7px;
            background: #eee5df;
        }

        .urun-resim-yok {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #927d6d;
            font-size: 30px;
            border: 1px solid #e5d7ca;
        }

        .urun-bilgi {
            min-width: 0;
            flex: 1;
        }

        .urun-kart h3 {
            margin: 2px 0 7px;
            color: #650017;
            font-size: 16px;
            overflow-wrap: anywhere;
        }

        .aciklama {
            margin: 0 0 8px;
            color: #766b64;
            font-size: 13px;
            line-height: 1.45;
            overflow-wrap: anywhere;
        }

        .fiyat {
            margin: 0;
            color: #800020;
            font-size: 16px;
            font-weight: bold;
        }

        .menu-kart {
            background: white;
            padding: 18px;
            margin-bottom: 20px;
            border-radius: 11px;
            border-top: 4px solid #800020;
            box-shadow: 0 5px 18px rgba(75,20,30,0.08);
        }

        .menu-baslik {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: auto;
            min-width: 145px;
            max-width: 100%;
            padding: 9px 18px;
            margin: 0 0 14px;
            background: #800020;
            color: white;
            border-radius: 6px;
            font-size: 16px;
            font-weight: bold;
            line-height: 1.3;
            border: none;
        }

        .menu-fiyat {
            margin: 10px 0 16px;
            color: #800020;
            font-size: 22px;
            font-weight: bold;
        }

        .eski-fiyat {
            color: #888;
            text-decoration: line-through;
            font-size: 15px;
            margin-right: 7px;
        }

        .indirim {
            display: inline-block;
            padding: 5px 9px;
            background: #800020;
            color: white;
            border-radius: 5px;
            font-size: 12px;
            font-weight: bold;
        }

        .indirim-tarih {
            color: #806f65;
            font-size: 13px;
            margin: -7px 0 15px;
        }

        .icerik-baslik {
            color: #650017;
            font-size: 16px;
            margin: 16px 0 12px;
        }

        .mesaj {
            background: white;
            padding: 25px 18px;
            margin-bottom: 20px;
            border-radius: 10px;
            border-top: 4px solid #800020;
            box-shadow: 0 5px 18px rgba(75,20,30,0.08);
            text-align: center;
        }

        .mesaj h2 {
            color: #800020;
            font-size: 20px;
        }

        .mesaj p {
            color: #766b64;
        }

        footer {
            margin-top: 35px;
            padding: 20px;
            text-align: center;
            background: #650017;
            color: #ead5bd;
            border-top: 4px solid #c49a58;
        }

        footer p {
            margin: 0;
        }

        @media (max-width: 650px) {

            header {
                padding: 22px 18px;
            }

            header h1 {
                font-size: 23px;
            }

            .container {
                margin: 22px auto;
                padding: 0 13px;
            }

            .kategori-kart {
                padding: 15px;
                margin-bottom: 17px;
            }

            .kategori-baslik {
                font-size: 19px;
            }

            .urunler {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .urun-kart {
                padding: 10px;
                gap: 10px;
            }

            .urun-resim,
            .urun-resim-yok {
                width: 90px;
                height: 90px;
            }

            .urun-kart h3 {
                font-size: 15px;
            }

            .menu-kart {
                padding: 15px;
            }

            .menu-fiyat {
                font-size: 20px;
            }
        }

        @media (max-width: 360px) {

            .urun-resim,
            .urun-resim-yok {
                width: 75px;
                height: 75px;
            }

        }

    </style>

</head>

<body>

<header>

    <div>

        <h1>
            <?= htmlspecialchars($restoran_adi, ENT_QUOTES, 'UTF-8') ?>
        </h1>

        <p>Menümüze hoş geldiniz. Lezzetlerimizi keşfedin.</p>

    </div>

</header>


<main class="container">

    <?php if ($hata !== ""): ?>

        <div class="mesaj">

            <h2>Menü görüntülenemiyor.</h2>

            <p>
                <?= htmlspecialchars($hata, ENT_QUOTES, 'UTF-8') ?>
            </p>

        </div>

    <?php else: ?>

        <div class="sayfa-aciklama">

            <h2>Menümüz</h2>

            <p>
                Özenle hazırlanan yiyecek ve içeceklerimizi inceleyebilirsiniz.
            </p>

        </div>


        <!-- NORMAL KATEGORİLER VE ÜRÜNLER -->

        <?php if (!empty($kategoriler)): ?>

            <h2 class="bolum-baslik">Yiyecek ve İçeceklerimiz</h2>

            <?php foreach ($kategoriler as $kategori): ?>

                <?php
                $urunler = $kategoriUrunleri[$kategori["id"]] ?? [];
                ?>

                <section class="kategori-kart">

                    <h3 class="kategori-baslik">

                        <?= htmlspecialchars(
                            $kategori["kategori_adi"],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </h3>


                    <?php if (!empty($urunler)): ?>

                        <div class="urunler">

                            <?php foreach ($urunler as $urun): ?>

                                <?php
                                $fotograf = fotografYolu($urun["fotograf"] ?? "");
                                ?>

                                <article class="urun-kart">

                                    <?php if ($fotograf !== ""): ?>

                                        <img
                                            class="urun-resim"
                                            src="<?= htmlspecialchars($fotograf, ENT_QUOTES, 'UTF-8') ?>"
                                            alt="<?= htmlspecialchars($urun["urun_adi"], ENT_QUOTES, 'UTF-8') ?>"
                                            loading="lazy"
                                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                        >

                                        <div class="urun-resim-yok" style="display:none;">
                                            📷
                                        </div>

                                    <?php else: ?>

                                        <div class="urun-resim-yok">
                                            📷
                                        </div>

                                    <?php endif; ?>


                                    <div class="urun-bilgi">

                                        <h3>
                                            <?= htmlspecialchars(
                                                $urun["urun_adi"],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </h3>

                                        <?php if (!empty($urun["aciklama"])): ?>

                                            <p class="aciklama">
                                                <?= htmlspecialchars(
                                                    $urun["aciklama"],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </p>

                                        <?php endif; ?>

                                        <p class="fiyat">
                                            <?= tl($urun["fiyat"]) ?>
                                        </p>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <p>Bu kategoride henüz aktif ürün bulunmuyor.</p>

                    <?php endif; ?>

                </section>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="mesaj">

                <h2>Henüz kategori bulunmuyor.</h2>

                <p>Ürünlerimiz eklendiğinde burada görüntülenecek.</p>

            </div>

        <?php endif; ?>


        <!-- ÖZEL MENÜLER -->

        <?php if (!empty($menuler)): ?>

            <h2 class="bolum-baslik">Özel Menülerimiz</h2>

            <?php foreach ($menuler as $menu): ?>

                <?php

                $urunler = $menuUrunleri[$menu["id"]] ?? [];

                $indirimVar = indirimAktifMi($menu);

                $normalFiyat = (float)$menu["menu_fiyati"];

                $indirimOrani = (float)$menu["indirim_orani"];

                $gosterilenFiyat = $indirimVar
                    ? $normalFiyat * (1 - $indirimOrani / 100)
                    : $normalFiyat;

                ?>

                <section class="menu-kart">

                    <h2 class="menu-baslik">

                        <?= htmlspecialchars(
                            $menu["menu_adi"],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </h2>


                    <?php if ($indirimVar): ?>

                        <p>

                            <span class="eski-fiyat">
                                <?= tl($normalFiyat) ?>
                            </span>

                            <span class="indirim">
                                %<?= rtrim(
                                    rtrim(
                                        number_format($indirimOrani, 2, '.', ''),
                                        '0'
                                    ),
                                    '.'
                                ) ?> indirim
                            </span>

                        </p>

                        <p class="menu-fiyat">
                            <?= tl($gosterilenFiyat) ?>
                        </p>


                        <?php if (
                            !empty($menu["indirim_baslangic"])
                            && !empty($menu["indirim_bitis"])
                        ): ?>

                            <p class="indirim-tarih">

                                İndirim geçerlilik tarihi:

                                <?= date(
                                    'd.m.Y H:i',
                                    strtotime($menu["indirim_baslangic"])
                                ) ?>

                                -

                                <?= date(
                                    'd.m.Y H:i',
                                    strtotime($menu["indirim_bitis"])
                                ) ?>

                            </p>

                        <?php endif; ?>


                    <?php else: ?>

                        <p class="menu-fiyat">
                            <?= tl($normalFiyat) ?>
                        </p>

                    <?php endif; ?>


                    <?php if (!empty($urunler)): ?>

                        <h3 class="icerik-baslik">Menü İçeriği</h3>

                        <div class="urunler">

                            <?php foreach ($urunler as $urun): ?>

                                <?php
                                $fotograf = fotografYolu($urun["fotograf"] ?? "");
                                ?>

                                <article class="urun-kart">

                                    <?php if ($fotograf !== ""): ?>

                                        <img
                                            class="urun-resim"
                                            src="<?= htmlspecialchars($fotograf, ENT_QUOTES, 'UTF-8') ?>"
                                            alt="<?= htmlspecialchars($urun["urun_adi"], ENT_QUOTES, 'UTF-8') ?>"
                                            loading="lazy"
                                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                        >

                                        <div class="urun-resim-yok" style="display:none;">
                                            📷
                                        </div>

                                    <?php else: ?>

                                        <div class="urun-resim-yok">
                                            📷
                                        </div>

                                    <?php endif; ?>


                                    <div class="urun-bilgi">

                                        <h3>
                                            <?= htmlspecialchars(
                                                $urun["urun_adi"],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </h3>


                                        <?php if (!empty($urun["aciklama"])): ?>

                                            <p class="aciklama">
                                                <?= htmlspecialchars(
                                                    $urun["aciklama"],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </p>

                                        <?php endif; ?>


                                        <p class="fiyat">
                                            <?= tl($urun["fiyat"]) ?>
                                        </p>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <p>Bu menüye bağlı aktif ürün bulunmuyor.</p>

                    <?php endif; ?>

                </section>

            <?php endforeach; ?>

        <?php endif; ?>


        <?php if (empty($kategoriler) && empty($menuler)): ?>

            <div class="mesaj">

                <h2>Menümüz henüz hazır değil.</h2>

                <p>Ürünlerimiz ve menülerimiz eklendiğinde burada görüntülenecek.</p>

            </div>

        <?php endif; ?>


    <?php endif; ?>

</main>


<footer>

    <p>Afiyet olsun!</p>

</footer>

</body>

</html>