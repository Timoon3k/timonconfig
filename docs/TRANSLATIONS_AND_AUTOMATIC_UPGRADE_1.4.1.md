# Poprawione tłumaczenia i automatyczne dokończenie aktualizacji — Core 1.4.1

Motyw pozostaje w wersji 0.18.0.

## Instalacja

1. **Wtyczki → Dodaj → Wyślij wtyczkę**: `timonconfigs-core-1.4.1.zip`, zastąp obecną wersję.
2. Nic więcej nie trzeba klikać. Pierwsza wizyta po wgraniu czyści pamięć podręczną LiteSpeed, a WP-Cron w ciągu kilku minut przełącza zapisane treści.

## Skąd brało się mieszanie języków

- Większość stron pochodziła z pamięci podręcznej sprzed aktualizacji. Nie miały skryptu językowego ani nowych tekstów.
- Przełączenie treści na pakiet Lifetime czekało na wejście administratora do kokpitu. Do tego czasu strony pokazywały stare akapity o pakiecie miesięcznym, a dla nich nie ma tłumaczeń.
- Części tekstów brakowało w słownikach, na przykład „Log in” i „Download TXT FILE” na kartach konfiguracji.

## Co się zmieniło

- Słowniki mają około 130 nowych tekstów i 14 wzorców w każdym z 7 języków: karty, panel klienta i właściciela, pobieranie, kasa, formularz danych konta.
- Zdania z linkami w środku czytają się jak jedno zdanie: bez spacji przed przecinkiem i kropką, bez wielkiej litery w środku.
- Tłumaczone są też daty, tytuł karty przeglądarki, nazwy krajów w kasie oraz komunikaty na całą stronę (logowanie, pobieranie, zakup).
- Dokumenty prawne pozostają po angielsku. Nad nimi jest o tym informacja w języku odwiedzającego.
- `TC_Upgrade` porównuje wersje wtyczki i motywu z ostatnio zapisanymi. Po zmianie czyści pamięć podręczną i raz uruchamia w WP-Cron te same kroki, które wcześniej wykonywała wizyta administratora.

Celowo bez tłumaczenia: nazwy konfiguracji, nazwy produktów, opinie z Discorda i teksty wpisane przez właściciela.

## Dodawanie tekstów

Każdy nowy tekst dla odwiedzających musi trafić do wszystkich plików w `wp-content/plugins/timonconfigs-core/data/language/`, w tej samej kolejności kluczy. Klucz z końcówką `|inline` to forma linku w środku zdania. Komunikaty `wp_die()` i etykiety pobierania pilnuje test.

## Testy

- `tests/language-integration.php` — słowniki, komunikaty na całą stronę i kompletność tekstów z kodu.
- `tests/language-browser.cjs` — skrypt strony w przeglądarce, bez WordPressa.
- `tests/lifetime-only-integration.php` — dokończenie aktualizacji bez wizyty administratora.
