<?php
/**
 * Cifratura delle copie del database e delle copie prima degli azzeramenti (v192).
 * Formato standard CMS (S/MIME, AES-256) con il certificato qui sotto: sul server c'è solo la parte pubblica,
 * per leggere una copia serve la chiave privata, che il server non ha. Per decifrare:
 *   openssl cms -decrypt -binary -inform DER -in FILE.p7m -inkey backup_chiave_privata.pem -out FILE
 */
declare(strict_types=1);

const BACKUP_CERTIFICATO = <<<'PEM'
-----BEGIN CERTIFICATE-----
MIIFPzCCAyegAwIBAgIUVt9ly7IoUDPHXg55F3Rjc+ARx8owDQYJKoZIhvcNAQEL
BQAwLjENMAsGA1UECgwESUdTQTEdMBsGA1UEAwwUSUdTQSBiYWNrdXAgZGF0YWJh
c2UwIBcNMjYxMjA1MjIxMTE2WhgPMjEyNjExMTEyMjExMTZaMC4xDTALBgNVBAoM
BElHU0ExHTAbBgNVBAMMFElHU0EgYmFja3VwIGRhdGFiYXNlMIICIjANBgkqhkiG
9w0BAQEFAAOCAg8AMIICCgKCAgEAnpVG53nXX12RDcSEyiH5qtUQWCOjJvPwvv7z
evwLNkSgsRrEj29Y7i0jCoMZJCUvDhmZye3alGq0WNSr2JD9WVQgnima32aJcbjA
SWjg9gJjYv2xH8T6/uSBqaAz52ZswfmycSc+rMj6Hknsq2YTQvfrl4QtN00I05TU
6tsdUYumbTzGYAzOHP85k/Fl/tcmKDi7Bocp2ueaI5/yXe+HHkgUQXUtESXQn8Rl
uPxeB1nRgZGyL14aP8IkaUlvRDkMqa5ZL+L1wXXqOSLYKrSJ3kld1rX0xsNLJMzr
LV7N1o6vWVRTE8OHtS9jFq7PzJkAW2zPfZ7JDs5rQZnbzDTNmaxjaZ0HfPGgYm8C
Nc8z1nkNgdTmNxaJoYUExSehM3kylon2QRgZ18mCKp+nCDhVxnevtJWKvTXHeW7a
ylGCIpqtrbTZ9MJnfhb007RWicSAFKZodhoJw+9wTqhif0HJ+8MJy9QM8qicZ5Hf
cMrkXk19IVP2O4YR0bIgt2gPlfwl5uXCfaZazSKUx325WSEf2h8tp8t3CXo1xTv4
MyRSdd5SrJ+T5pqPFbhIayOQ4/fIkBHbRgM7z3nODKUWbxjIeWEk68KRg2WgUqAX
WO8GWiniuDbrNJvO5U9zShyFbYTcsJPlCzIt/p1aZJRuPNMuTmH3KdoEyKl/ebJv
VbzMdPUCAwEAAaNTMFEwHQYDVR0OBBYEFHS0upFs1Fhm5oTXHwBLiusCHnjkMB8G
A1UdIwQYMBaAFHS0upFs1Fhm5oTXHwBLiusCHnjkMA8GA1UdEwEB/wQFMAMBAf8w
DQYJKoZIhvcNAQELBQADggIBAJak8V/gAp8/tnZKm9nRD5GIP2voVrDRDjdNvGM2
8wcaAXjcuiKso+vSTlTK9VZBheIPVAB11oiobY4hqr5+A6eUjXiivYq6K9NruL6x
TxF4K1CzsaZimQViFEs+qJVPkMRsFKioQFgAse9+9FY8JhdAu7i8+GIWvngZaM7p
vBt0Ew2rNleMSf1h0Liun7dMGjkASrrKKG8k3RxvxT0Mn5tApcplC6tDcYeuI/Pm
QgZ6gugu3AJuVZZLw5/twcP97fPl3SkEr3xLfBIBiiDpfbKqGLslgC516d56VK4K
pcI6oeKrWL599FZCMv3dxQsCKSZcVxW8WGqa67Fex/YHdKdQNIkDD1Y3vP5QxHBY
8m5S+OW6c2mlDlKySoP5sFEGoc3H+0zDhJjb2/vof+ma9TYhqzhZdGsyJGyPkp2p
3pV0JNAKAf4JTiH6LZaCLmgh5oI+ighTjEccBcnZ4fk8ZqFDgPVASWvBeuCmv7VW
vG6nhP31G+RCspBvsGOY0duvmKQMVkf9ogQNyizEm6VilstOw+LsYbPLvFqrHsMr
CV7pxZ/H3GO1V4t+DyzFtCV7dHIqjWmvWizuh47rNu03fFCW/7soJSiAJF+Aww3C
e1P6wzeDzvDRW1YFcWa7BxwPuD6G/tH1xsP3WynI6w0NB1uDcgiJP66Ymi/E+Wjs
CTlA
-----END CERTIFICATE-----
PEM;

/** true se il PHP del server sa cifrare (estensione openssl con CMS). */
function backup_cifra_disponibile(): bool { return function_exists('openssl_cms_encrypt'); }

/** Cifra $src in $src.p7m e cancella l'originale; restituisce il nome del file cifrato (o l'originale se non si può cifrare). */
function backup_cifra_file(string $src): string
{
    if (!backup_cifra_disponibile() || !is_file($src) || str_ends_with($src, '.p7m')) return $src;
    $dst = $src . '.p7m';
    if (!openssl_cms_encrypt($src, "$dst.tmp", BACKUP_CERTIFICATO, null, OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, OPENSSL_CIPHER_AES_256_CBC) || !@filesize("$dst.tmp")) {
        @unlink("$dst.tmp"); throw new RuntimeException('Cifratura della copia non riuscita: ' . (openssl_error_string() ?: 'errore sconosciuto'));
    }
    if (!@rename("$dst.tmp", $dst)) throw new RuntimeException('Cifratura della copia non completata.');
    @unlink($src);
    return $dst;
}

/** Cifra le copie rimaste in chiaro (backup del database e copie prima degli azzeramenti o della divisione per azienda). */
function backup_cifra_esistenti(string $allegati): array
{
    $n = ['database' => 0, 'azzeramenti' => 0, 'errori' => []];
    if (!backup_cifra_disponibile()) { $n['errori'][] = 'openssl_cms_encrypt non disponibile'; return $n; }
    foreach (glob("$allegati/backup_db/db_*.sql.gz") ?: [] as $f) { try { backup_cifra_file($f); $n['database']++; } catch (Throwable $e) { $n['errori'][] = basename($f) . ': ' . $e->getMessage(); } }
    foreach (array_merge(glob("$allegati/backup_azzeramenti/*.json") ?: [], glob("$allegati/archivio/*.json") ?: []) as $f) { try { backup_cifra_file($f); $n['azzeramenti']++; } catch (Throwable $e) { $n['errori'][] = basename($f) . ': ' . $e->getMessage(); } }
    return $n;
}
