# Jeden pakiet VIP Lifetime, zima i języki — Core 1.4.0 / motyw 0.18.0

Baza: Core 1.3.3 i motyw 0.17.3.

## Instalacja

1. Zrób kopię bazy i plików.
2. **Wtyczki → Dodaj → Wyślij wtyczkę**: `timonconfigs-core-1.4.0.zip`, zastąp obecną wersję.
3. **Wygląd → Motywy → Dodaj → Wyślij motyw**: `timonconfigs-theme-0.18.0.zip`, zastąp obecną wersję.
4. Otwórz kokpit jako administrator. Jednorazowa zmiana na jeden pakiet wykonuje się wtedy sama.
5. Wyczyść LiteSpeed Cache.
6. Otwórz **Narzędzia → TimonConfigs setup** i popraw własne teksty z listy.

## Jeden pakiet

- Cennik, strona główna, panel członka, kasa, ustawienia, treści prawne i SEO oferują tylko VIP Lifetime (80 €, jednorazowo). Darmowe konfiguracje nadal są w katalogu.
- `/vip-monthly/` i `/checkout/monthly/` przekierowują na stałe (301) do `/vip-lifetime/`.
- Przy pierwszym wejściu administratora strona „VIP Monthly” przechodzi w szkic, linki do niej znikają z menu, a ustawienia motywu dla tego planu są usuwane. Zmieniane są tylko niezmienione teksty startowe. Przed zmianą treści, ustawień i opisów SEO powstaje kopia.
- Własne teksty, w których nadal jest mowa o abonamencie, nie są zmieniane. Ich lista jest w **Narzędzia → TimonConfigs setup**.

### Wcześniejsi subskrybenci

Aktualizacja **nie anuluje** trwających subskrypcji i nikomu nie odbiera opłaconego dostępu. Dopóki subskrypcja w ArraySubs jest aktywna, operator płatności może pobierać kolejne raty.

1. W ArraySubs anuluj trwające subskrypcje i sprawdź je w Stripe oraz PayPal.
2. Produkt „VIP Monthly” zostaw w WooCommerce do końca ostatniej subskrypcji. Nie da się go kupić, a jego strona przekierowuje na VIP Lifetime.
3. Dopiero gdy nie ma trwających subskrypcji, wyłącz ArraySubs. Sprzedaż Lifetime go nie potrzebuje.

Członek z trwającą subskrypcją widzi w panelu datę końca opłaconego okresu i przycisk zatrzymania odnowień. Pozostali nie widzą żadnych opcji cyklicznych. Dostęp na 30 dni nadany ręcznie na Discordzie działa jak dotąd.

## Śnieg i czapka

Śnieg ma te same parametry co na majewskitomasz.pl: drobne kropki, 80 na ekran (45 na telefonie), bardzo wolny ruch razem ze stroną. Nie zasłania klikania. Każdy może go wyłączyć w stopce. Nie pada u osób z ograniczonymi animacjami w systemie. Czapka jest nakładką na logo w nagłówku, więc plik logo się nie zmienia.

Po sezonie: **Wygląd → Dostosuj → TimonConfigs site content**, odznacz śnieg i czapkę, wyczyść pamięć podręczną.

## Płatności w stopce

Miniatury Stripe, karty debetowej (Visa, Mastercard) i PayPal są obrazkami SVG w motywie. To informacja, nie konfiguracja: bramki włącza się w WooCommerce.

## Języki

Języki: angielski, polski, niemiecki, francuski, hiszpański, włoski, portugalski, niderlandzki.

1. Wybór odwiedzającego ze stopki (ciasteczko `tc_lang`) jest najważniejszy.
2. Bez wyboru decyduje kraj: nagłówek Cloudflare, a bez niego adres IP sprawdzany w tabelach we wtyczce. Adres nie jest wysyłany do żadnej usługi ani zapisywany.
3. Gdy kraj nie ma swojego języka na liście, decyduje język przeglądarki, a potem angielski.

HTML z serwera pozostaje angielski, więc pamięć podręczna i Google widzą jedną wersję. Tłumaczenie nakłada przeglądarka. Kasa korzysta z oficjalnych pakietów językowych WordPressa i WooCommerce, które wtyczka pobiera w tle; bez nich działa słownik.

Po angielsku zostają dokumenty prawne oraz treści wpisane przez właściciela: opisy konfiguracji, FAQ i opinie.

Słowniki są w `wp-content/plugins/timonconfigs-core/data/language/`. Tabele krajów odświeża `tools/build-ip-country-data.py`.

## Sprawdzenie

- `tests/lifetime-only-integration.php` — przejście na jeden pakiet, kopie i nienaruszone treści właściciela.
- `tests/language-integration.php` — kraje, słowniki i pakiety językowe (z atrapą WordPress.org).
- Pozostałe testy integracyjne: WooCommerce 10.3.5 i 11.3.2 na WordPressie 6.8.3.

Do sprawdzenia na działającej stronie: prawdziwa płatność Stripe i PayPal, role na Discordzie, pobieranie pakietów językowych przez hosting.
