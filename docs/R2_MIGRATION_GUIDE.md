# Instrukcja Przeniesienia Grafik na Cloudflare R2

Ta instrukcja opisuje, jak skonfigurować i przenieść pliki memów z lokalnego dysku na **Cloudflare R2 Object Storage**.

---

## 🛠️ Krok 1: Konfiguracja Cloudflare R2

1. Zaloguj się do swojego panelu **Cloudflare**.
2. Przejdź do zakładki **R2 Object Storage** w menu po lewej stronie.
3. Kliknij **Create bucket** i stwórz nowy kubełek (np. `meme-elo`). Zapamiętaj jego nazwę.
4. Skopiuj swój **Account ID** (znajdziesz go na stronie głównej R2 po prawej stronie lub w URL panelu).
5. Kliknij **Manage R2 API Tokens** i stwórz nowy token API:
   - Uprawnienia (Permissions): **Edit** (lub Admin, wymagany jest zapis i usuwanie).
   - Skopiuj wygenerowane dane: **Access Key ID** oraz **Secret Access Key**.

---

## 📝 Krok 2: Konfiguracja w kodzie aplikacji

Otwórz plik [includes/config.php](file:///c:/Users/wowkd/Desktop/Antigraviti%20Condes/meme_elo_5/includes/config.php) i uzupełnij go swoimi danymi:

```php
// Włącz integrację z R2
define('R2_ENABLED', true);

// Dane uwierzytelniające
define('R2_ACCOUNT_ID', 'TWOJ_ACCOUNT_ID');
define('R2_ACCESS_KEY_ID', 'TWOJ_ACCESS_KEY_ID');
define('R2_SECRET_ACCESS_KEY', 'TWOJ_SECRET_ACCESS_KEY');
define('R2_BUCKET_NAME', 'NAZWA_KUBELKA');

// Opcjonalnie: Publiczny URL (jeśli włączyłeś publiczny dostęp w Cloudflare)
// Np. https://pub-1234.r2.dev lub https://cdn.twojadomena.pl
define('R2_PUBLIC_URL', 'https://pub-xxxxxx.r2.dev');
```

> [!TIP]
> Jeśli włączysz publiczny dostęp w Cloudflare R2 i ustawisz `R2_PUBLIC_URL`, strona będzie bezpośrednio przekierowywać przeglądarkę do serwerów Cloudflare CDN. Odciąży to Twój serwer PHP i przyspieszy ładowanie obrazków.
>
> Jeśli pozostawisz `R2_PUBLIC_URL` puste, aplikacja będzie generować bezpieczne, tymczasowe linki (pre-signed URLs) ważne przez 24 godziny.

---

## 🔍 Krok 3: Test połączenia

Przed uruchomieniem migracji, upewnij się, że połączenie działa poprawnie.

Uruchom skrypt diagnostyczny z poziomu przeglądarki:
👉 **http://localhost:8088/tools/test_r2.php**

Lub w terminalu:
```bash
php tools/test_r2.php
```

Jeśli konfiguracja jest poprawna, powinieneś zobaczyć komunikat:
`SUCCESS: Cloudflare R2 integration is fully functional!`

---

## 🚀 Krok 4: Migracja istniejących plików

Gdy test przebiegnie pomyślnie, możesz przenieść wszystkie lokalne pliki do chmury.

Uruchom skrypt migracji w przeglądarce:
👉 **http://localhost:8088/tools/migrate_to_r2.php**

Lub w terminalu:
```bash
php tools/migrate_to_r2.php
```

### Co robi skrypt migracji?
1. Odczytuje wszystkie wpisy o memach z bazy danych SQLite (`memes.db`).
2. Wyszukuje odpowiednie pliki lokalne w katalogu `meme/`.
3. Przesyła je na Cloudflare R2 zachowując oryginalne nazwy plików.
4. Po udanym przesłaniu **kasuje plik lokalny**, aby zwolnić miejsce na dysku.
5. Pomija pliki, które nie zostały znalezione lokalnie (mogły zostać już wcześniej zmigrowane).

---

## 🔄 Przepływ pracy po wdrożeniu R2

Po włączeniu `R2_ENABLED = true`:
- **Wyświetlanie**: Skrypt `serve_image.php?f=nazwa_mema` automatycznie przekierowuje (302 Redirect) na serwery Cloudflare R2.
- **Dodawanie memów**: Formularz uploadu (`upload.php` i panel admina) zapisuje plik tymczasowo, wysyła na R2, kasuje plik tymczasowy i zapisuje rekord w bazie danych.
- **Usuwanie**: Usunięcie mema (przez użytkownika w głosowaniu lub admina w panelu) kasuje rekord z bazy danych oraz usuwa powiązany obiekt z Cloudflare R2.
