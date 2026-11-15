# Ręczne Monthly i powrót na Discord — Core 1.3.3

Ręczne nadanie roli Monthly przez zatwierdzonego Ownera zapewnia 30 dni dostępu od daty tego zdarzenia w audycie Discorda. Zasada obejmuje także osoby, które nigdy nie logowały się na stronie. Nadanie roli nie tworzy zamówienia ani płatnej subskrypcji.

Po zakończeniu ręcznego okresu system przywraca Free Member i usuwa Monthly, jeśli użytkownik nie ma innego ważnego uprawnienia. Aktywna opłacona Monthly nadal zapewnia Monthly; Lifetime zachowuje Lifetime. Wygaśnięcie ręcznego nadania nie anuluje ani nie zmienia rozliczeń Stripe, PayPal, WooCommerce lub ArraySubs.

## Nadawanie i termin

Nadaj Monthly normalnie w Discordzie, używając konta wymienionego w **Discord membership → Approved Owner Discord user IDs**. System rozpoznaje potwierdzone zdarzenie dodania skonfigurowanej roli Monthly. Odczyt tej samej roli lub tego samego zdarzenia nie przesuwa terminu. Nowe odebranie i ponowne nadanie przez Ownera rozpoczyna nowy okres.

Przy pierwszym uruchomieniu mogą zostać zakończone także potwierdzone ręczne nadania starsze niż 30 dni, odnalezione w zachowanym audycie. Bieżąca opłacona subskrypcja na stronie nadal ma pierwszeństwo.

Nieznanych dat starych nadań system nie zgaduje. Discord przechowuje audyt przez ograniczony czas, zwykle 45 dni. Dla starego ręcznego dostępu bez bieżącej płatnej subskrypcji możesz wykonać nowe odebranie i ponowne nadanie roli, jeśli zamierzasz przyznać nowe 30 dni. Nie resetuj w ten sposób ról aktywnej płatnej subskrypcji: celowe odebranie VIP może uruchomić istniejącą obsługę moderacji i anulowania. Późniejsze nadanie przez inne konto nie jest przejmowane jako nadanie Ownera.

## Subskrybent wracający na serwer

Wcześniej brak dawnej roli zarządzanej przez stronę powodował ręczną weryfikację nawet po ponownym dołączeniu do serwera. Nowa synchronizacja porównuje datę dołączenia z ostatnim potwierdzonym posiadaniem roli i ponownie sprawdza opłacony dostęp oraz historię moderacji. Potwierdzony powrót pozwala przywrócić ważny VIP. Niepełny audyt, nieprawidłowe daty i błędy dostawców wymagają ponowienia lub ręcznej kontroli.

Celowe odebranie VIP przez Staff/Owner pozostaje odrębnym działaniem moderacyjnym. Naturalny koniec ręcznych 30 dni nie jest taką moderacją i nie uruchamia anulowania płatnej subskrypcji.

## Aktualizacja i działanie automatyczne

1. Wgraj `artifacts/timonconfigs-core-1.3.3.zip` jako aktualizację TimonConfigs Core. Motyw pozostaje w wersji 0.17.3.
2. Sprawdź identyfikatory serwera, Monthly, Lifetime i Free oraz zatwierdzone konta Ownera. Istniejący token bota pozostaje prywatnie na serwerze; funkcja wymaga odczytu audytu i zarządzania tymi rolami. Rola bota musi znajdować się powyżej ról, którymi zarządza.
3. Zapewnij uruchamianie zadań WordPressa przez cron hostingu co minutę. Regularny audyt jest planowany co pięć minut; zaległe strony audytu są przetwarzane porcjami. Dokładny czas zewnętrznej zmiany roli zależy również od dostępności API Discorda.
4. W panelu **TimonConfigs Woo + Discord** sprawdź diagnostykę audytu. Dla kont strony odśwież role po zakończeniu synchronizacji.

Przy błędzie API, limicie żądań, utracie blokady lub nieznanym stanie płatności system ponawia pracę bez uznawania błędu za wygaśnięcie opłaconego dostępu. Osoby bez konta strony mają osobne prywatne rekordy według identyfikatora Discorda; system nie tworzy im fikcyjnych kont WordPressa.

Push do GitHub nie potwierdza instalacji aktualizacji na hostingu. Nie uruchamiaj ponownie setupu strony ani importu Rank Math dla tej zmiany.
