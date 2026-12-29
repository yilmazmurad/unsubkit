[English](README.md) | **Türkçe**

# unsubkit

[![CI](https://github.com/yilmazmurad/unsubkit/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/unsubkit/actions/workflows/ci.yml)

**RFC 8058 tek tıkla abonelikten çıkma** ve **RFC 2369 `List-Unsubscribe`** için framework bağımsız PHP 8.3+ araç seti.

## Neden

2024’ten beri Gmail ve Yahoo, toplu göndericilerden tek tıkla çıkışı zorunlu tutuyor:

- `List-Unsubscribe` başlığında bir **https** URI bulunmalı
- `List-Unsubscribe-Post: List-Unsubscribe=One-Click` eklenmeli
- HTTPS uç noktası, gövdesi `List-Unsubscribe=One-Click` olan `POST` isteğinde kullanıcıdan ikinci bir tık istemeden aboneliği sonlandırmalı
- İletide her iki başlığı da kapsayan geçerli bir DKIM imzası olmalı

RFC 2369 `List-Unsubscribe` başlığını tanımlar (çoğunlukla `mailto:` ve isteğe bağlı HTTP URI). RFC 8058 ise posta sağlayıcısının onay sayfası açmadan çıkış yapabilmesi için tek tıklık POST işaretini ekler.

`unsubkit` başlık üretimini, durumsuz imzalı jetonları, PSR-15 POST uç noktasını ve uyumluluk denetimini kapsar. E-posta göndermez; Laravel, Symfony, Magento veya başka bir framework’e bağlı değildir.

## Özellikler

- `ListUnsubscribe` üreticisi: https / mailto URI, isteğe bağlı one-click POST başlığı, RFC 5322 satır katlama
- Döndürme için anahtar kimlikli (`kid`) HMAC-SHA256 `TokenSigner`
- `UnsubscribeUrl` yardımcısı (sorgu parametresi veya yol parçası)
- PSR-15 `OneClickUnsubscribeHandler` ve isteğe bağlı middleware
- GET/HEAD asla abonelikten çıkarmaz; varsayılan onay sayfası RFC 8058 gövdesini POST eder
- Mevcut `List-Unsubscribe` / `List-Unsubscribe-Post` başlıkları için `Auditor`
- Komut satırı: `bin/unsubkit-audit`

## Gereksinimler

- PHP >= 8.3
- PSR-7 / PSR-15 / PSR-17 arayüzleri (`psr/http-message`, `psr/http-server-handler`, `psr/http-server-middleware`, `psr/http-factory`)

Çalışma zamanı bağımlılıkları yalnızca bu PSR arayüzleridir.

## Kurulum

Bu paket Packagist’te **yayımlanmaz**. GitHub VCS deposundan kurulur.

Önce depoyu ekleyin, sonra paketi isteyin:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/yilmazmurad/unsubkit"
        }
    ],
    "require": {
        "yilmazmurad/unsubkit": "^1.0"
    }
}
```

```bash
composer require yilmazmurad/unsubkit:^1.0
```

İlk sürümden sonra bakımcı `v1.0.0` etiketini koyar. Etiket yokken Composer `"minimum-stability": "dev"` veya `dev-main` gibi bir dal kısıtı isteyebilir.

## Kullanım

### 1. List-Unsubscribe başlıklarını üretmek

```php
use Yilmazmurad\Unsubkit\ListUnsubscribe;

$headers = ListUnsubscribe::create()
    ->withHttps('https://example.com/unsubscribe?token=' . $token)
    ->withMailto('leave@example.com', 'unsubscribe')
    ->oneClick()
    ->headers();

// [
//   'List-Unsubscribe' => '<https://example.com/unsubscribe?token=...>, <mailto:leave@example.com?subject=unsubscribe>',
//   'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
// ]
```

HTTPS URI’ler başta yazılır. Mailto konusu yüzde kodlamasıyla yazılır. One-click kipi en az bir https URI ister; `http://` adreslerini, CR/LF enjeksiyonunu ve göreli URI’leri reddeder.

Ham ileti üreticileri için katlanmış satırlar (URI listesi virgülden bölünebiliyorsa `<= 78` karakter):

```php
foreach (ListUnsubscribe::create()->withHttps($url)->oneClick()->fold() as $line) {
    $raw .= $line . "\r\n";
}
```

#### Symfony Mailer

```php
use Symfony\Component\Mime\Email;
use Yilmazmurad\Unsubkit\ListUnsubscribe;

$headers = ListUnsubscribe::create()
    ->withHttps($unsubscribeUrl)
    ->withMailto('leave@example.com', 'unsubscribe')
    ->oneClick()
    ->headers();

$email = (new Email())->subject('Merhaba');
foreach ($headers as $name => $value) {
    $email->getHeaders()->addTextHeader($name, $value);
}
```

#### PHPMailer

```php
use PHPMailer\PHPMailer\PHPMailer;
use Yilmazmurad\Unsubkit\ListUnsubscribe;

$mail = new PHPMailer(true);
foreach (ListUnsubscribe::create()->withHttps($unsubscribeUrl)->oneClick()->headers() as $name => $value) {
    $mail->addCustomHeader($name, $value);
}
```

`unsubkit` Symfony Mailer veya PHPMailer’a bağımlı değildir.

### 2. Durumsuz imzalı jetonlar

Çıkış URI’si alıcıyı ve listeyi tanımlamalıdır. RFC 8058, taklit edilmesi zor bir bileşen önerir. `TokenSigner`, alıcı kimliği, liste/konu kimliği, üretim zamanı ve isteğe bağlı son kullanma içeren HMAC-SHA256 jetonları (base64url) üretir.

```php
use Yilmazmurad\Unsubkit\KeyRing;
use Yilmazmurad\Unsubkit\SigningKey;
use Yilmazmurad\Unsubkit\TokenSigner;
use Yilmazmurad\Unsubkit\UnsubscribeUrl;

$keys = new KeyRing(
    new SigningKey('2026-12', getenv('UNSUB_KEY_CURRENT')), // en az 32 bayt
    [new SigningKey('2026-06', getenv('UNSUB_KEY_PREVIOUS'))],
);

$signer = new TokenSigner($keys);
$token = $signer->issue('user-42', 'newsletter', ttlSeconds: 60 * 60 * 24 * 30);

$url = new UnsubscribeUrl($signer, 'https://example.com/unsubscribe');
$https = $url->build('user-42', 'newsletter', ttlSeconds: 60 * 60 * 24 * 30);
// https://example.com/unsubscribe?token=...

$pathUrl = new UnsubscribeUrl(
    $signer,
    'https://example.com/unsubscribe',
    \Yilmazmurad\Unsubkit\TokenPlacement::Path,
);
// https://example.com/unsubscribe/<token>
```

Doğrulama `hash_equals` kullanır. Hatalar tiplidir: `MalformedTokenException`, `InvalidSignatureException`, `UnknownKeyIdException`, `ExpiredTokenException`. `tryVerify()` fırlatmak yerine `TokenVerificationResult` döner.

İmza güncel anahtarla atılır; doğrulama halkadaki herhangi bir anahtarla yapılır. Döndürmek için eski güncel anahtarı önceki anahtarlar listesine alın.

### 3. PSR-15 tek tık uç noktası

`Content-Type: application/x-www-form-urlencoded` **veya** `multipart/form-data` ile gelen ve gövdesinde `List-Unsubscribe=One-Click` bulunan POST, jetonu doğrular, dinleyicinizi çağırır ve **200** döner. İşleyici yönlendirme yapmaz.

GET ve HEAD **asla** abonelikten çıkarmaz. Bağlantı tarayıcıları ve önden yükleyiciler GET atar. Varsayılan üretici, aynı one-click gövdesini POST eden sade bir HTML form döner. GET için 405 istiyorsanız `confirmationRenderer: null` verin.

```php
use Nyholm\Psr7\Factory\Psr17Factory; // veya herhangi bir PSR-17 uygulaması
use Yilmazmurad\Unsubkit\Http\HtmlConfirmationRenderer;
use Yilmazmurad\Unsubkit\Http\OneClickUnsubscribeHandler;
use Yilmazmurad\Unsubkit\UnsubscribeListener;
use Yilmazmurad\Unsubkit\UnsubscribeRequest;

$listener = new class implements UnsubscribeListener {
    public function unsubscribe(UnsubscribeRequest $request): void
    {
        // Mutlaka idempotent olmalı: aynı alıcı/liste için ikinci POST başarılı bir no-op’tur.
        // $request->payload->recipientId, $request->payload->listId
    }
};

$factory = new Psr17Factory();
$handler = new OneClickUnsubscribeHandler(
    signer: $signer,
    listener: $listener,
    tokenExtractor: $url,
    responseFactory: $factory,
    streamFactory: $factory,
    confirmationRenderer: new HtmlConfirmationRenderer($factory, $factory),
);
```

Slim tarzı:

```php
$app->map(['GET', 'HEAD', 'POST'], '/unsubscribe', $handler);
```

Mezzio / herhangi bir PSR-15 hattı:

```php
use Yilmazmurad\Unsubkit\Http\OneClickUnsubscribeMiddleware;

$app->pipe('/unsubscribe', new OneClickUnsubscribeMiddleware($handler));
```

Davranış özeti:

| Durum | Kod |
| --- | --- |
| Geçerli one-click POST | 200, boş veya kısa gövde, yönlendirme yok |
| Onay açıkken GET/HEAD | 200 HTML form (HEAD gövdesi boş) |
| Onay kapalıyken GET | 405 `Allow: POST` |
| Diğer yöntemler | 405 ve `Allow` |
| Eksik/geçersiz one-click gövdesi | 400 |
| Eksik veya bozuk jeton | 400 |
| Bozuk imza, bilinmeyen `kid`, süresi dolmuş | 403 |

Hata yanıtları `application/problem+json` kullanır. Bunu değiştirmek için kendi `ErrorResponder` uygulamanızı verin.

İşleyici, framework gövdeyi önceden ayrıştırdıysa onu okur; aksi halde ham akışı ayrıştırır.

### 4. Uyumluluk denetimi

```php
use Yilmazmurad\Unsubkit\Auditor;

$report = (new Auditor())->audit($rawHeaders); // başlık dizgesi veya dizisi
echo $report->format();
if ($report->hasErrors()) {
    // eksik başlık, https URI yok, http URI, eksik/yanlış Post başlığı, enjeksiyon, ...
}
```

Denetleyici RFC 5322 başlıklarını açar, birden fazla URI kabul eder, yorumları yok sayar. Sık görülen bulgular:

- **error**: `List-Unsubscribe` yok, https URI yok, `http` URI, eksik veya yanlış `List-Unsubscribe-Post`, CR/LF enjeksiyonu, göreli URI
- **warning**: yalnızca mailto (RFC 2369 için geçerli, Gmail/Yahoo one-click için değil), açılı ayraç içinde boşluk, ikiden fazla URI, yinelenen başlık

DKIM, hem `List-Unsubscribe` hem `List-Unsubscribe-Post` başlığını kapsamalıdır. Bu kütüphane DKIM’i yalnızca başlık metninden denetleyemez.

### 5. Komut satırı

```bash
php bin/unsubkit-audit ileti-basliklari.txt
php bin/unsubkit-audit < ileti-basliklari.txt
```

Çıkış kodu `0` hata yok demektir (uyarı olabilir). `1` en az bir hata, `2` girdinin okunamadığı anlamına gelir.

## Güvenlik notları

- **GET asla abonelikten çıkarmaz.** Önden yükleyiciler ve güvenlik tarayıcıları alıcıları listeden düşürmemelidir.
- Jetonlar HMAC ile imzalanır. Anahtarları gizli tutun, en az 32 bayt kullanın, `kid` ile döndürün.
- One-click POST çerez veya HTTP kimlik doğrulaması taşımaz. URI’deki imzalı jeton doğrulayıcıdır.
- Dinleyici idempotent olmalıdır; posta sağlayıcıları POST’u yineleyebilir.
- Mümkünse URI’ye ham e-posta adresi koymayın; opak alıcı kimliği kullanın.
- DKIM, `List-Unsubscribe` ve `List-Unsubscribe-Post` başlıklarını kapsamalıdır.

## Test

```bash
composer install
composer test
composer stan
composer lint
composer validate --strict
```

CI aynı denetimleri PHP 8.3, 8.4 ve 8.5 üzerinde çalıştırır.

## Lisans

MIT. Telif hakkı (c) 2026 Murat Yılmaz. Bkz. [LICENSE](LICENSE).
