# RESTORAN QR SİSTEMİ

## Proje Hakkında

Restoran QR Sistemi, restoranların dijital ortama taşınmasını ve restoranlara ait ürün bilgilerinin müşterilere QR kod bağlantısı üzerinden sunulmasını sağlayan web tabanlı bir projedir.

Proje kapsamında restoran sahipleri kendilerine ait hesaplar üzerinden sisteme giriş yapabilir, restoran bilgilerini ve ürünlerini düzenleyebilir. Yöneticiler ise sistem genelindeki işlemleri gerçekleştirebilir.

Müşteriler, kendilerine sunulan restoran bağlantısı üzerinden ilgili restorana ait ürünleri ve ürün bilgilerini görüntüleyebilir.

## Projenin Amacı

Bu projenin amacı, restoranlara ait ürün bilgilerinin dijital ortamda düzenli bir şekilde sunulmasını sağlamak ve restoran sahiplerinin işlemlerini tek bir sistem üzerinden gerçekleştirebileceği bir yapı oluşturmaktır.

Ayrıca farklı restoranlara ait verilerin birbirinden bağımsız tutulması ve her restoranın yalnızca kendi bilgilerine erişebilmesi hedeflenmiştir.

## Kullanılan Teknolojiler

Projede aşağıdaki teknolojiler kullanılmıştır:

- **PHP:** Sunucu taraflı işlemlerin gerçekleştirilmesi.
- **HTML:** Web sayfalarının yapısının oluşturulması.
- **CSS:** Sayfaların tasarımının ve görünümünün düzenlenmesi.
- **JavaScript:** Sayfalardaki etkileşimli işlemlerin gerçekleştirilmesi.
- **MySQL:** Verilerin saklanması ve yönetilmesi.
- **phpMyAdmin:** Veritabanı işlemlerinin gerçekleştirilmesi.
- **XAMPP:** Yerel sunucu ortamının oluşturulması.
- **Composer:** PHP kütüphanelerinin yönetilmesi.
- **PHPMailer:** E-posta gönderim işlemlerinin gerçekleştirilmesi.

## Sistem Özellikleri

### 1. Yönetici İşlemleri

- Yönetici giriş sistemi.
- Restoran başvurularının görüntülenmesi.
- Restoran başvurularının onaylanması veya reddedilmesi.
- Başvuru durumlarının güncellenmesi.
- Kullanıcı ve restoran bilgilerinin kontrol edilmesi.
- Sistem genelindeki işlemlerin takip edilmesi.

### 2. Restoran Sahibi İşlemleri

- Restoran sahibi kayıt ve giriş sistemi.
- E-posta doğrulama işlemi.
- Şifre yenileme işlemi.
- Restorana ait bilgilerin görüntülenmesi.
- Restorana özel kategori ve ürün işlemleri.
- Ürün ekleme, düzenleme ve silme.
- Ürün fotoğraflarının seçilmesi.
- Ortak görsel havuzundan yararlanılması.

### 3. Ürün ve Kategori İşlemleri

- Yeni kategori oluşturma.
- Kategorileri görüntüleme ve düzenleme.
- Ürün ekleme ve silme.
- Ürün açıklaması ve fiyatı belirleme.
- Ürün fotoğrafı seçme.
- Restoranlara ait ürün bilgilerinin birbirinden bağımsız tutulması.

### 4. Özel Ürün Listeleri ve İndirimler

- Özel ürün listeleri oluşturma.
- Listeye ürün ekleme.
- Fiyat belirleme.
- İndirim oranı tanımlama.
- Başlangıç ve bitiş tarihlerini belirleme.
- Aktiflik durumunu düzenleme.

### 5. Stok İşlemleri

- Stok malzemesi ekleme.
- Malzeme miktarlarını takip etme.
- Stok giriş ve çıkış işlemleri.
- Birim maliyet bilgilerinin hesaplanması.
- Kritik stok durumlarının görüntülenmesi.
- Ürün reçetelerinin oluşturulması.

### 6. İşlem Kayıtları

Sistem içerisinde gerçekleştirilen belirli işlemler kayıt altına alınmaktadır. Bu kayıtlar sayesinde yapılan işlemlerin takip edilmesi sağlanmaktadır.

### 7. Müşteri Ekranı

Müşteriler, kendilerine sunulan restoran bağlantısındaki restoran numarası üzerinden ilgili restorana ait ürünleri görüntüleyebilir.

Bu ekranda restoranın ürünleri, kategorileri, ürün açıklamaları, fiyatları ve görselleri görüntülenebilir.

## Veritabanı

Projenin veritabanı MySQL kullanılarak oluşturulmuştur. Veritabanı adı:

`restoran_qr`

Projede kullanılan veritabanı tabloları şunlardır:

1. `admin`
2. `ayarlar`
3. `gorseller`
4. `islem_kayitlari`
5. `kategoriler`
6. `ozel_menuler`
7. `ozel_menu_urunleri`
8. `restoranlar`
9. `restoran_eposta_dogrulama`
10. `restoran_sahipleri`
11. `sifre_sifirlama`
12. `stok_hareketleri`
13. `stok_malzemeleri`
14. `urunler`
15. `urun_receteleri`

Veritabanı dışa aktarılarak proje dosyaları içerisinde SQL dosyası olarak eklenmiştir.

## Kurulum

Projeyi kendi bilgisayarınızda çalıştırmak için aşağıdaki adımları izleyebilirsiniz.

### 1. Gerekli Programların Kurulması

Projeyi çalıştırmak için aşağıdaki programlara ihtiyaç vardır:

- XAMPP
- Visual Studio Code
- Web tarayıcısı

### 2. XAMPP'ın Başlatılması

1. XAMPP Control Panel programını açın.
2. Apache modülünü başlatın.
3. MySQL modülünü başlatın.
4. Her iki servisin de çalıştığını kontrol edin.

### 3. Proje Dosyalarının Yerleştirilmesi

1. Proje klasörünü XAMPP'ın `htdocs` dizinine kopyalayın.
2. Proje klasörünün adının `restoran-QR` olduğundan emin olun.

Proje dizini aşağıdaki gibi olmalıdır:

`C:\xampp\htdocs\restoran-QR`

### 4. Veritabanının Oluşturulması

1. Tarayıcıdan `http://localhost/phpmyadmin` adresini açın.
2. Yeni bir veritabanı oluşturun.
3. Veritabanının adını `restoran_qr` olarak belirleyin.
4. Karakter karşılaştırmasını `utf8mb4` uyumlu bir seçenek olarak ayarlayın.

### 5. SQL Dosyasının İçe Aktarılması

1. phpMyAdmin üzerinden `restoran_qr` veritabanını seçin.
2. Üst menüden **İçe Aktar** sekmesine tıklayın.
3. Proje içerisindeki `restoran_qr.sql` dosyasını seçin.
4. İçe aktarma işlemini başlatın.
5. Tabloların başarıyla oluşturulduğunu kontrol edin.

### 6. Veritabanı Bağlantısının Kontrol Edilmesi

Proje içerisindeki `config/baglanti.php` dosyasını açın.

Veritabanı bağlantı bilgilerinin aşağıdaki ayarlarla uyumlu olması gerekir:

- Sunucu: `localhost`
- Veritabanı: `restoran_qr`
- Karakter seti: `utf8mb4`

Bilgisayarınızdaki MySQL kullanıcı adı ve şifresine göre bağlantı bilgilerini düzenleyin.

### 7. E-posta Ayarlarının Kontrol Edilmesi

E-posta gönderim işlemleri için kullanılan dosya:

`config/mail_gonder.php`

E-posta doğrulama ve şifre yenileme işlemlerinin çalışabilmesi için bu dosyadaki e-posta gönderim ayarlarının yapılandırılması gerekir.

### 8. Projenin Çalıştırılması

XAMPP üzerinde Apache ve MySQL servisleri çalışırken tarayıcıdan aşağıdaki adresi açın:

`http://localhost/restoran-QR/`

Yönetici giriş ekranına ulaşmak için:

`http://localhost/restoran-QR/admin/panel.php`

Restoran sahibi giriş ekranına ulaşmak için:

`http://localhost/restoran-QR/restoran_giris.php`

Müşteri ekranı ise ilgili restoranın kimlik numarası kullanılarak açılan bağlantı üzerinden görüntülenebilir.

## Ekran Görüntüleri

Projenin farklı bölümlerine ait ekran görüntüleri aşağıda yer almaktadır.

### 1. Yönetici Giriş Ekranı

![Yönetici Giriş Ekranı](screenshots/admin-giris.png)

### 2. Yönetici Paneli

![Yönetici Paneli](screenshots/admin-panel.png)

### 3. Restoran Sahibi Giriş Ekranı

![Restoran Sahibi Giriş Ekranı](screenshots/restoran-giris.png)

### 4. Restoran Başvuru Ekranı

![Restoran Başvuru Ekranı](screenshots/restoran-basvuru.png)

### 5. Kategori ve Ürün İşlemleri

![Kategori ve Ürün İşlemleri](screenshots/kategori-urun.png)

### 6. Görsel Havuzu

![Görsel Havuzu](screenshots/gorsel-havuzu.png)

### 7. Stok İşlemleri

![Stok İşlemleri](screenshots/stok-islemleri.png)

### 8. Müşteri Ekranı

![Müşteri Ekranı](screenshots/musteri-ekrani.png)

## Proje Dosyaları

Proje klasöründe aşağıdaki dosya ve klasörler bulunmaktadır:

- `admin/` – Yönetici sayfaları.
- `config/` – Veritabanı bağlantısı ve e-posta ayarları.
- `uploads/` – Yüklenen görsellerin saklandığı klasör.
- `vendor/` – Composer tarafından yüklenen PHP kütüphaneleri.
- `restoran_qr.sql` – Veritabanı dışa aktarım dosyası.
- PHP dosyaları – Sistemin farklı işlevlerini gerçekleştiren sayfalar.

## Geliştirici Bilgileri

**Proje Adı:** Restoran QR Sistemi

**Proje Türü:** Web Tabanlı Yazılım Projesi

**Kullanılan Veritabanı:** MySQL

**Geliştirme Ortamı:** XAMPP

**Programlama Dili:** PHP

## Teşekkür

Bu projenin geliştirilmesi sürecinde emeği geçen, bilgi ve deneyimleriyle bize katkı sağlayan öğretmenimize teşekkür ederiz.

Projenin hazırlanmasında görev alan tüm ekip arkadaşlarımıza emekleri ve katkıları için teşekkür ederiz.

**Teşekkür ederiz.**

**Restoran QR Sistemi Proje Ekibi**
