<?php
session_start();

require_once __DIR__ . "/../config/baglanti.php";

// Yalnızca sistem yöneticisi erişebilir.
if (!isset($_SESSION["admin_id"])) {
    header("Location: sistem_giris.php");
    exit;
}

// Filtreler
$kullanici_turu = $_GET["kullanici_turu"] ?? "";
$islem_turu = trim($_GET["islem_turu"] ?? "");
$baslangic = $_GET["baslangic"] ?? "";
$bitis = $_GET["bitis"] ?? "";
$arama = trim($_GET["arama"] ?? "");

// Sayfalama
$sayfa = filter_input(INPUT_GET, "sayfa", FILTER_VALIDATE_INT);
$sayfa = $sayfa && $sayfa > 0 ? $sayfa : 1;

$limit = 20;
$offset = ($sayfa - 1) * $limit;

// SQL koşulları
$where = [];
$parametreler = [];

if (in_array($kullanici_turu, ["sistem", "restoran"], true)) {
    $where[] = "kullanici_turu = ?";
    $parametreler[] = $kullanici_turu;
} else {
    $kullanici_turu = "";
}

if ($islem_turu !== "") {
    $where[] = "islem_turu = ?";
    $parametreler[] = $islem_turu;
}

if ($baslangic !== "") {
    $tarih = DateTime::createFromFormat("Y-m-d", $baslangic);

    if ($tarih && $tarih->format("Y-m-d") === $baslangic) {
        $where[] = "tarih >= ?";
        $parametreler[] = $baslangic . " 00:00:00";
    } else {
        $baslangic = "";
    }
}

if ($bitis !== "") {
    $tarih = DateTime::createFromFormat("Y-m-d", $bitis);

    if ($tarih && $tarih->format("Y-m-d") === $bitis) {
        $where[] = "tarih <= ?";
        $parametreler[] = $bitis . " 23:59:59";
    } else {
        $bitis = "";
    }
}

if ($arama !== "") {
    $where[] = "(
        aciklama LIKE ?
        OR islem_turu LIKE ?
        OR ip_adresi LIKE ?
        OR CAST(kullanici_id AS CHAR) LIKE ?
        OR CAST(restoran_id AS CHAR) LIKE ?
    )";

    $kelime = "%" . $arama . "%";

    $parametreler[] = $kelime;
    $parametreler[] = $kelime;
    $parametreler[] = $kelime;
    $parametreler[] = $kelime;
    $parametreler[] = $kelime;
}

$whereSql = "";

if (!empty($where)) {
    $whereSql = "WHERE " . implode(" AND ", $where);
}

// Toplam kayıt sayısı
$toplamSorgu = $db->prepare(
    "SELECT COUNT(*)
     FROM islem_kayitlari
     $whereSql"
);

$toplamSorgu->execute($parametreler);

$toplamKayit = (int) $toplamSorgu->fetchColumn();

$toplamSayfa = max(1, (int) ceil($toplamKayit / $limit));

// Geçerli sayfayı kontrol et.
if ($sayfa > $toplamSayfa) {
    $sayfa = $toplamSayfa;
    $offset = ($sayfa - 1) * $limit;
}

// İşlem kayıtlarını getir.
$kayitSorgu = $db->prepare(
    "SELECT
        id,
        kullanici_turu,
        kullanici_id,
        restoran_id,
        islem_turu,
        aciklama,
        ip_adresi,
        tarih
     FROM islem_kayitlari
     $whereSql
     ORDER BY tarih DESC, id DESC
     LIMIT $limit OFFSET $offset"
);

$kayitSorgu->execute($parametreler);

$kayitlar = $kayitSorgu->fetchAll(PDO::FETCH_ASSOC);

// Genel istatistikler
$istatistikSorgu = $db->query(
    "SELECT
        COUNT(*) AS toplam,
        SUM(CASE WHEN kullanici_turu = 'sistem' THEN 1 ELSE 0 END) AS sistem,
        SUM(CASE WHEN kullanici_turu = 'restoran' THEN 1 ELSE 0 END) AS restoran
     FROM islem_kayitlari"
);

$istatistik = $istatistikSorgu->fetch(PDO::FETCH_ASSOC);

// Filtrede kullanılacak işlem türleri
$islemTurleriSorgu = $db->query(
    "SELECT DISTINCT islem_turu
     FROM islem_kayitlari
     ORDER BY islem_turu ASC"
);

$islemTurleri = $islemTurleriSorgu->fetchAll(PDO::FETCH_COLUMN);

// URL oluşturma
function sayfaUrl($yeniSayfa)
{
    $parametreler = $_GET;
    $parametreler["sayfa"] = $yeniSayfa;

    return "?" . http_build_query($parametreler);
}

// Güvenli çıktı
function guvenli($deger)
{
    return htmlspecialchars(
        (string) ($deger ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

?>

<!DOCTYPE html>
<html lang="tr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>İşlem Kayıtları</title>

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
            padding: 28px 20px;
            border-bottom: 4px solid #c49a58;
        }

        .ust-kapsayici {
            max-width: 1350px;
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
            color: white;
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
            max-width: 1350px;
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
            padding: 20px;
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
            font-size: 25px;
            color: #650017;
        }

        .filtre-kart {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 22px;
            border-top: 4px solid #c49a58;
            box-shadow: 0 4px 15px rgba(70, 20, 20, 0.06);
        }

        .filtre-kart h3 {
            color: #650017;
            margin: 0 0 18px;
            font-size: 17px;
        }

        .filtre-form {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .form-grup label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            color: #555;
            margin-bottom: 7px;
        }

        .form-grup input,
        .form-grup select {
            width: 100%;
            padding: 11px;
            border: 1px solid #ddd0c6;
            border-radius: 6px;
            font-size: 13px;
            outline: none;
        }

        .form-grup input:focus,
        .form-grup select:focus {
            border-color: #8b001e;
        }

        .filtre-butonlar {
            display: flex;
            align-items: end;
            gap: 10px;
        }

        .buton {
            display: inline-block;
            padding: 11px 17px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-size: 13px;
            font-weight: bold;
            transition: 0.2s;
        }

        .filtrele {
            background: #650017;
            color: white;
        }

        .filtrele:hover {
            background: #8b001e;
        }

        .temizle {
            background: #eee5df;
            color: #555;
        }

        .temizle:hover {
            background: #ddd0c6;
        }

        .tablo-baslik {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 14px;
        }

        .tablo-baslik h3 {
            color: #650017;
            margin: 0;
            font-size: 18px;
        }

        .tablo-baslik span {
            color: #777;
            font-size: 13px;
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
            min-width: 1100px;
            border-collapse: collapse;
        }

        th {
            background: #650017;
            color: white;
            padding: 15px 12px;
            text-align: left;
            font-size: 13px;
            white-space: nowrap;
        }

        td {
            padding: 14px 12px;
            border-bottom: 1px solid #eee5df;
            font-size: 13px;
            color: #444;
            vertical-align: top;
        }

        tbody tr:hover {
            background: #fcf7f3;
        }

        .tur {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }

        .sistem {
            color: #176b32;
            background: #e1f5e6;
        }

        .restoran {
            color: #795000;
            background: #fff3cd;
        }

        .islem-etiket {
            color: #650017;
            font-weight: bold;
        }

        .aciklama {
            max-width: 350px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .ip {
            color: #777;
            white-space: nowrap;
        }

        .bos {
            padding: 45px 20px;
            text-align: center;
            background: white;
            border-radius: 10px;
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

        .sayfalama {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 7px;
            margin-top: 22px;
        }

        .sayfalama a,
        .sayfalama span {
            padding: 9px 13px;
            border-radius: 5px;
            text-decoration: none;
            font-size: 13px;
        }

        .sayfalama a {
            background: white;
            color: #650017;
            border: 1px solid #e4d8ce;
        }

        .sayfalama a:hover {
            background: #650017;
            color: white;
        }

        .sayfalama .aktif {
            background: #650017;
            color: white;
            border: 1px solid #650017;
        }

        footer {
            text-align: center;
            color: #999;
            font-size: 12px;
            padding: 25px 10px;
        }

        @media (max-width: 800px) {

            .istatistik {
                grid-template-columns: 1fr;
            }

            .filtre-form {
                grid-template-columns: 1fr 1fr;
            }

        }

        @media (max-width: 550px) {

            .filtre-form {
                grid-template-columns: 1fr;
            }

            .filtre-butonlar {
                flex-direction: column;
                align-items: stretch;
            }

            .filtre-butonlar .buton {
                text-align: center;
            }

            header h1 {
                font-size: 21px;
            }

        }

    </style>

</head>

<body>

<header>

    <div class="ust-kapsayici">

        <div>
            <h1>İşlem Kayıtları</h1>
            <p>Sistem ve restoran kullanıcılarının işlem geçmişi</p>
        </div>

        <a class="geri" href="sistem_paneli.php">
            ← Yönetici Paneline Dön
        </a>

    </div>

</header>


<div class="container">

    <div class="sayfa-baslik">

        <h2>İşlem Geçmişi</h2>

        <p>
            Sistem üzerinde gerçekleştirilen işlemleri buradan takip edebilirsiniz.
        </p>

    </div>


    <div class="istatistik">

        <div class="istatistik-kart">

            <span>Toplam İşlem</span>

            <strong>
                <?= (int) ($istatistik["toplam"] ?? 0) ?>
            </strong>

        </div>

        <div class="istatistik-kart">

            <span>Sistem Yöneticisi İşlemleri</span>

            <strong>
                <?= (int) ($istatistik["sistem"] ?? 0) ?>
            </strong>

        </div>

        <div class="istatistik-kart">

            <span>Restoran Sahibi İşlemleri</span>

            <strong>
                <?= (int) ($istatistik["restoran"] ?? 0) ?>
            </strong>

        </div>

    </div>


    <div class="filtre-kart">

        <h3>İşlem Filtreleme</h3>

        <form method="GET" class="filtre-form">

            <div class="form-grup">

                <label for="kullanici_turu">
                    Kullanıcı Türü
                </label>

                <select name="kullanici_turu" id="kullanici_turu">

                    <option value="">Tüm Kullanıcılar</option>

                    <option
                        value="sistem"
                        <?= $kullanici_turu === "sistem" ? "selected" : "" ?>
                    >
                        Sistem Yöneticisi
                    </option>

                    <option
                        value="restoran"
                        <?= $kullanici_turu === "restoran" ? "selected" : "" ?>
                    >
                        Restoran Sahibi
                    </option>

                </select>

            </div>


            <div class="form-grup">

                <label for="islem_turu">
                    İşlem Türü
                </label>

                <select name="islem_turu" id="islem_turu">

                    <option value="">Tüm İşlemler</option>

                    <?php foreach ($islemTurleri as $tur): ?>

                        <option
                            value="<?= guvenli($tur) ?>"
                            <?= $islem_turu === $tur ? "selected" : "" ?>
                        >
                            <?= guvenli($tur) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="form-grup">

                <label for="arama">
                    Arama
                </label>

                <input
                    type="text"
                    name="arama"
                    id="arama"
                    placeholder="Açıklama, IP, kullanıcı veya restoran ID..."
                    value="<?= guvenli($arama) ?>"
                >

            </div>


            <div class="form-grup">

                <label for="baslangic">
                    Başlangıç Tarihi
                </label>

                <input
                    type="date"
                    name="baslangic"
                    id="baslangic"
                    value="<?= guvenli($baslangic) ?>"
                >

            </div>


            <div class="form-grup">

                <label for="bitis">
                    Bitiş Tarihi
                </label>

                <input
                    type="date"
                    name="bitis"
                    id="bitis"
                    value="<?= guvenli($bitis) ?>"
                >

            </div>


            <div class="filtre-butonlar">

                <button type="submit" class="buton filtrele">
                    Filtrele
                </button>

                <a href="islem_kayitlari.php" class="buton temizle">
                    Temizle
                </a>

            </div>

        </form>

    </div>


    <div class="tablo-baslik">

        <h3>Kayıtlı İşlemler</h3>

        <span>
            <?= $toplamKayit ?> kayıt bulundu.
        </span>

    </div>


    <?php if (!empty($kayitlar)): ?>

        <div class="tablo-kapsayici">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Kullanıcı Türü</th>
                        <th>Kullanıcı ID</th>
                        <th>Restoran ID</th>
                        <th>İşlem Türü</th>
                        <th>Açıklama</th>
                        <th>IP Adresi</th>
                        <th>Tarih</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($kayitlar as $kayit): ?>

                        <tr>

                            <td>
                                #<?= (int) $kayit["id"] ?>
                            </td>

                            <td>

                                <?php if ($kayit["kullanici_turu"] === "sistem"): ?>

                                    <span class="tur sistem">
                                        Sistem Yöneticisi
                                    </span>

                                <?php else: ?>

                                    <span class="tur restoran">
                                        Restoran Sahibi
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= (int) $kayit["kullanici_id"] ?>
                            </td>

                            <td>
                                <?= $kayit["restoran_id"] !== null
                                    ? (int) $kayit["restoran_id"]
                                    : "-" ?>
                            </td>

                            <td>
                                <span class="islem-etiket">
                                    <?= guvenli($kayit["islem_turu"]) ?>
                                </span>
                            </td>

                            <td>
                                <div class="aciklama">
                                    <?= nl2br(guvenli($kayit["aciklama"])) ?>
                                </div>
                            </td>

                            <td>
                                <span class="ip">
                                    <?= guvenli($kayit["ip_adresi"] ?? "-") ?>
                                </span>
                            </td>

                            <td>
                                <?= guvenli(date(
                                    "d.m.Y H:i:s",
                                    strtotime($kayit["tarih"])
                                )) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>


        <?php if ($toplamSayfa > 1): ?>

            <div class="sayfalama">

                <?php if ($sayfa > 1): ?>

                    <a href="<?= guvenli(sayfaUrl(1)) ?>">
                        İlk
                    </a>

                    <a href="<?= guvenli(sayfaUrl($sayfa - 1)) ?>">
                        Önceki
                    </a>

                <?php endif; ?>


                <span class="aktif">
                    <?= $sayfa ?> / <?= $toplamSayfa ?>
                </span>


                <?php if ($sayfa < $toplamSayfa): ?>

                    <a href="<?= guvenli(sayfaUrl($sayfa + 1)) ?>">
                        Sonraki
                    </a>

                    <a href="<?= guvenli(sayfaUrl($toplamSayfa)) ?>">
                        Son
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>


    <?php else: ?>

        <div class="bos">

            <div class="ikon">📋</div>

            <h3>İşlem Kaydı Bulunamadı</h3>

            <p>
                Seçtiğiniz filtrelere uygun işlem kaydı bulunmuyor.
            </p>

        </div>

    <?php endif; ?>

</div>


<footer>
    © <?= date("Y") ?> Restoran Yönetim Sistemi
</footer>

</body>
</html>