Polski | [English](README.en.md)

# Wysyłka do Paczkomatu (InPost) dla VirtueMart

Wtyczka metody dostawy dla VirtueMart 4 i Joomla 5. Klient wybiera Paczkomat InPost przy składaniu zamówienia na oficjalnej mapie InPost GeoWidget. Jeśli nie skonfigurujesz tokenu GeoWidget, klient wpisze kod paczkomatu ręcznie.

> **Znaki towarowe i brak powiązań z InPost:** *InPost* i *Paczkomat* są zarejestrowanymi znakami towarowymi InPost sp. z o.o. Ten projekt jest niezależną wtyczką open source dla VirtueMart. InPost nie jest z nim powiązany, nie rekomenduje go i go nie rozwija.
>
> **Pochodzenie:** wtyczka jest następczynią wtyczki paczkomatów InPost dla VirtueMart z 2015 roku, której autorem jest Norbert Sulżycki.

## Funkcje

- Interaktywna mapa **InPost GeoWidget v5** w wysuwanym panelu w koszyku VirtueMart i przy składaniu zamówienia (gdy skonfigurujesz token API). Obsługuje standardowy odbiór paczek (`parcelCollect`) i płatność za pobraniem (`parcelCollectPayment`).
- **Zgodność z AJAX i ładowanie mapy na żądanie:** wtyczka rejestruje swój CSS i skrypt sterujący przez `WebAssetManager` przy pierwszym wczytaniu koszyka. Dla własnych szablonów OPC ma idempotentny zapasowy skrypt startowy w `#cart-js`. SDK GeoWidget wczytuje się dopiero przy pierwszym otwarciu mapy w widocznym kontenerze.
- **Pole do ręcznego wpisania kodu paczkomatu**, gdy nie ustawisz tokenu GeoWidget. Klawisz Enter w tym polu nie wysyła przypadkiem formularza koszyka.
- **Sprawdzanie po stronie serwera przy składaniu zamówienia** (`plgVmOnCheckoutCheckDataShipment`): klient musi wybrać paczkomat, zanim potwierdzi zamówienie. Wtyczka nie blokuje koszyków z produktami wirtualnymi ani koszyków bez wysyłki.
- **Odporna obsługa sesji i zapis w zamówieniu:** wybrany paczkomat pozostaje zapisany po nieudanej lub anulowanej płatności. Wtyczka usuwa go, gdy klient opróżni koszyk albo potwierdzi zamówienie z inną metodą. Jeśli wiersza wysyłki nie da się zapisać, wtyczka zapisuje paczkomat w historii zamówienia (`#__virtuemart_order_histories`).
- Standardowe ograniczenia VirtueMart, ceny i przeliczanie walut: kraje, kategorie dozwolone i blokujące, zakres wagi, zakres liczby produktów, zakres wartości zamówienia, koszt wysyłki, opłata za opakowanie, reguła podatkowa i próg darmowej wysyłki (z obsługą lokalnych separatorów tysięcy).
- Kod i adres wybranego paczkomatu widać w szczegółach zamówienia na stronie sklepu, w e-mailach z zamówieniem, na fakturze i w widoku do druku (przez `plgVmOnShowOrderFEShipment`) oraz w szczegółach zamówienia w panelu administracyjnym. Dane są widoczne także wtedy, gdy później wyłączysz publikację metody dostawy.
- Wbudowane tłumaczenia dla wszystkich 9 krajów Grupy InPost i Europy Środkowej: czeski (`cs-CZ`), niderlandzki (`nl-NL`), angielski (`en-GB`), francuski (`fr-FR`), niemiecki (`de-DE`), włoski (`it-IT`), polski (`pl-PL`), portugalski (`pt-PT`), słowacki (`sk-SK`) i hiszpański (`es-ES`).

## Wymagania i przetestowane wersje

- **PHP:** minimum `8.1.0+`, **zalecane `8.3+`** (zgodnie z [wymaganiami technicznymi Joomla 5.4](https://manual.joomla.org/docs/5.4/get-started/technical-requirements/)). Wtyczka deklaruje tę wersję w `<php_minimum>8.1</php_minimum>` dla mechanizmu aktualizacji Joomla, a metoda `preflight()` w `src/script.php` wymusza ją przy instalacji i aktualizacji.
- **Joomla / VirtueMart:** wtyczka jest przeznaczona dla **Joomla 5.x** i **VirtueMart 4.x**. Używa API Joomla 5: `Factory`, `DatabaseInterface`, `HtmlDocument` / `WebAssetManager`, skryptu instalacyjnego `ServiceProviderInterface` i dwuargumentowych metod `SessionInterface`. Nie korzysta z przestarzałych warstw zgodności Joomla 3/4/5.

| Składnik | Przetestowana wersja | Uwagi |
|---|---|---|
| PHP | `8.3.37` (Docker, testy na żywo) / `8.1`, `8.2`, `8.3.36` i `8.4` (testy offline i CI) | Minimum `8.1.0`, zalecane `8.3+` |
| Joomla | `5.4.10` (Cassiopeia) | Czysta instalacja z pliku ZIP, składanie zamówienia i e-maile z zamówieniem (Mailpit), odinstalowanie |
| VirtueMart | `4.8.8.11687` (dane przykładowe) | Zamówienie jako gość i przez AJAX (`oncheckout_ajax=1`), blokowanie i zmiana metody z paczkomatem, darmowa wysyłka, kwoty w formacie lokalnym, widoki zamówienia w panelu administracyjnym i na stronie sklepu |
| Przeglądarka | Chromium przez Playwright `1.65.1` (komputer i emulacja Pixel 7) | Metoda pojawia się po zmianie kraju i liczby sztuk przez AJAX, otwieranie i zamykanie mapy, obsługa klawiaturą, ręczne wpisanie kodu, ścisła polityka CSP z nonce (`tests/browser/`) |

> **Joomla 6:** wtyczka jeszcze jej nie obsługuje, bo sam VirtueMart 4.8.8 nie jest gotowy na Joomla 6. Wtyczka jest do tego przygotowana. Testy na żywo na Joomla 5.4.10 z włączoną opcją „Rejestruj przestarzałe elementy API” („Log Deprecated API”) nie zapisały w dzienniku żadnego ostrzeżenia o przestarzałym API pochodzącego z wtyczki. Kod używa tylko dwuargumentowego API sesji i innych aktualnych (nieprzestarzałych) interfejsów Joomla 5.

## Instalacja

Nazwy menu Joomla pochodzą z polskiej wersji panelu administracyjnego Joomla 5.4. W nawiasach są nazwy z wersji angielskiej. Pakiet instalacyjny VirtueMart nie zawiera języka polskiego, dlatego menu VirtueMart ma nazwy angielskie.

1. Pobierz `plg_vmshipment_parcellocker-X.Y.Z.zip` z [GitHub Releases](https://github.com/PlayerPL/vm-parcellocker/releases) albo zbuduj go lokalnie poleceniem `./build/build.sh`.
2. W panelu administracyjnym Joomla przejdź do **System → Instaluj → Rozszerzenia** (*System → Install → Extensions*) i wczytaj pakiet ZIP.
3. Włącz wtyczkę. Przejdź do **System → Zarządzanie → Dodatki** (*System → Manage → Plugins*), wyszukaj **Wysyłka do Paczkomatu (InPost) dla VirtueMart** (*Parcel Locker Shipping for VirtueMart (InPost)*, `vmshipment / parcellocker`) i ustaw jej status na **Włączony** (*Enabled*).
4. Przejdź do **VirtueMart → Shop → Shipment Methods → New**. Jako wtyczkę metody dostawy wybierz **Wysyłka do Paczkomatu (InPost) dla VirtueMart**, skonfiguruj ustawienia i zapisz.

## Konfiguracja

1. Pobierz publiczny **token API GeoWidget** z konta w Managerze Paczek InPost na `manager.paczkomaty.pl` (**Moje konto → API → Geowidget**). Do testów w środowisku Sandbox pobierz token z `sandbox-manager.paczkomaty.pl` (zobacz oficjalną [dokumentację InPost GeoWidget v5](https://dokumentacja-inpost.atlassian.net/wiki/spaces/PL/pages/50069505/Geowidget+v5)).
2. Wklej token w polu **Token InPost GeoWidget** w konfiguracji metody dostawy VirtueMart.

| Ustawienie | Do czego służy |
|---|---|
| **Token InPost GeoWidget** | Publiczny token API GeoWidget z `manager.paczkomaty.pl` (albo z `sandbox-manager.paczkomaty.pl` dla środowiska Sandbox). Gdy pole jest puste, klient przy składaniu zamówienia widzi zwykłe pole tekstowe do ręcznego wpisania kodu paczkomatu. |
| **Środowisko InPost GeoWidget** | **Produkcja** (`geowidget.inpost.pl`) dla tokenów działającego sklepu albo **Sandbox** (`sandbox-easy-geowidget-sdk.easypack24.net`) dla tokenów testowych z `sandbox-manager.paczkomaty.pl`. |
| **Tryb InPost GeoWidget** | **Standardowy odbiór paczek** (`parcelCollect`, domyślnie): standardowe punkty odbioru paczek. **Obsługa pobrania COD** (`parcelCollectPayment`): punkty, które obsługują płatność za pobraniem (COD). |
| **Styl przycisku mapy** | Gotowy wygląd przycisków otwierania i zamykania mapy w koszyku: **Przycisk główny (domyślny z szablonu)** (`primary`, domyślnie), **Przycisk drugorzędny** (`secondary`), **Przycisk obrysowy** (`outline`), **Styl InPost (żółty)** (`inpost`) albo **Link tekstowy** (`link`). Wtyczka pomija to ustawienie, gdy wypełnisz pole **Własne klasy CSS przycisku**. |
| **Własne klasy CSS przycisku** | Opcjonalne klasy CSS oddzielone spacjami, które wtyczka dodaje do przycisków mapy (działają klasy Bootstrap, UIkit i Tailwind CSS, np. `hover:bg-yellow-400 md:px-4 py-0.5 w-1/2`). Gdy pole nie jest puste, zastępuje ustawienie **Styl przycisku mapy**. |
| **Kraje / Kategorie / Kategorie blokujące** | Standardowe ograniczenia dostępności VirtueMart. |
| **Minimalna waga / Maksymalna waga / Minimalna liczba produktów / Maksymalna liczba produktów / Minimalna wartość zamówienia / Maksymalna wartość zamówienia** | Liczbowe progi minimalne i maksymalne (domyślna **Maksymalna waga**: `25`, domyślna **Jednostka wagi**: `KG`). |
| **Koszt wysyłki / Opłata za opakowanie / Podatek / Darmowa wysyłka od kwoty** | Ceny wysyłki i próg darmowej wysyłki (`salesPrice >= free_shipment`). Wtyczka przelicza je z waluty ustawionej w metodzie na walutę sprzedawcy. Pola przyjmują lokalne separatory dziesiętne i tysięcy (np. `12,50` albo `1.000,00`). Niejednoznaczne wartości z jednym separatorem i trzema cyframi po nim, takie jak `1.000` albo `1,000`, wtyczka odrzuca przy zapisie i wyświetla ostrzeżenie. Pole zachowuje wtedy poprzednio zapisaną wartość (`0.250` i inne wartości zaczynające się od `0` wtyczka czyta jako ułamki dziesiętne). |
| **Logotypy** | Opcjonalny obraz wyświetlany obok nazwy metody dostawy. |

## Content Security Policy (CSP)

- **Zasoby wtyczki:** pliki strony sklepu (`media/plg_vmshipment_parcellocker/css/parcellocker.css`, `media/plg_vmshipment_parcellocker/js/parcellocker.js`) i panelu administracyjnego (`media/plg_vmshipment_parcellocker/css/parcellocker-admin.css`) to zewnętrzne pliki rejestrowane przez `WebAssetManager` Joomla. HTML wtyczki nie ma atrybutów inline `onclick`, `onkeydown` ani `style`. Przy pełnym wczytaniu strony wtyczka nie dodaje żadnego skryptu inline. Dlatego nie powoduje naruszeń CSP przy ścisłej polityce z nonce (bez `'unsafe-inline'` w `script-src`). Sprawdziliśmy to z dodatkiem Joomla „System - Nagłówki HTTP” („System - HTTP Headers”).
- **Odpowiedzi AJAX koszyka:** VirtueMart może odświeżyć koszyk przez AJAX (`tmpl=component`) albo inne rozszerzenie może wczytać koszyk żądaniem AJAX z jQuery. Wtedy wtyczka dodaje do `#cart-js` mały skrypt ładujący przez `vmJsApi::addJScript()`. Potrzebują go rozszerzenia typu one-page checkout, których pierwsze wczytanie strony nie zawierało `parcellocker.js`. VirtueMart wypisuje ten skrypt jako inline `<script>` bez nonce, więc ścisła polityka CSP go blokuje. W standardowych koszykach VirtueMart nie ma to znaczenia, bo `parcellocker.js` jest już wczytany w `<head>`.
- **Rdzeń VirtueMart przy ścisłej CSP:** sam VirtueMart 4.8.8 korzysta ze skryptów inline i atrybutów obsługi zdarzeń inline. Po usunięciu `'unsafe-inline'` z `script-src` wybór kraju nie odświeża już koszyka, a przyciski liczby sztuk przestają go aktualizować. Na stronie produktu nie działa też przycisk dodawania do koszyka („Add to Cart”). Sprawdź swój sklep, zanim wymusisz taką politykę.
- **InPost GeoWidget v5:** SDK wczytuje do strony swój skrypt i arkusz stylów, a mapę wyświetla w ramce iframe. Żądania danych i kafelków mapy wychodzą z tej ramki, więc polityka twojej strony ich nie obejmuje. Hosty zmierzone w Chromium (Sandbox z tokenem Sandbox; Produkcja wczytana z tym samym tokenem, więc jej żądania danych w ramce zwracały 403):

  | Dyrektywa | Produkcja | Sandbox |
  |---|---|---|
  | `script-src`, `style-src` | `https://geowidget.inpost.pl` | `https://sandbox-easy-geowidget-sdk.easypack24.net` |
  | `frame-src` | `https://geowidget-app.inpost.pl` | `https://sandbox-easy-geowidget.easypack24.net` |

  SDK dodaje też inline elementy `<style>` i inline atrybut `style` w swojej ramce iframe. Ścisła dyrektywa `style-src` je blokuje. W testach mapa nadal działała, ale jeśli widżet wygląda źle, dodaj `'unsafe-inline'` do `style-src`.

## Dane zapisywane w zamówieniu

Po potwierdzeniu zamówienia wtyczka zapisuje w tabeli `#__virtuemart_shipment_plg_parcellocker` wiersz, który zawiera:

- standardowe metadane wysyłki VirtueMart (`virtuemart_order_id`, `order_number`, `virtuemart_shipmentmethod_id`, samą nazwę w `shipment_name`, `order_weight` jako `decimal(15,4)`, `shipment_weight_unit`, `shipment_cost`, `shipment_package_fee`, `tax_id`),
- `locker_code` (`varchar(50)`): oczyszczony kod paczkomatu,
- `locker_address` (`varchar(300)`): oczyszczony adres (ulica, miasto) zwrócony przez GeoWidget (pusty w trybie ręcznym).

Ten sam wiersz może też zapisać inna wtyczka przez wyzwalacz (trigger) integracji `plgVmOnStoreParcelLockerForOrder`. Służy on do zamówień, których klient nie składa w koszyku sklepu. Tabela i kolumny są te same. Zobacz [API integracji dla innych wtyczek](#api-integracji-dla-innych-wtyczek).

## API integracji dla innych wtyczek

Inna wtyczka, na przykład integracja płatności, może tworzyć zamówienia VirtueMart na podstawie żądania server-to-server, które nie ma sesji klienta. Taka wtyczka może zapisać paczkomat klienta dla zamówienia przez wyzwalacz `plgVmOnStoreParcelLockerForOrder`, dostępny od wersji 1.1.0. Zwykłe składanie zamówienia go nie potrzebuje: wtyczka sama zapisuje paczkomat, gdy klient potwierdza zamówienie.

Wyzwalacz przyjmuje te parametry, w tej kolejności:

- `VirtueMartCart $cart`: koszyk, z którego powstało zamówienie. Produkty i ceny muszą być już przygotowane, bo na ich podstawie wtyczka oblicza zapisywaną wagę zamówienia i decyduje o darmowej wysyłce. Puste `cartPrices` jest dopuszczalne i oznacza brak darmowej wysyłki.
- `array $order`: tablica zwrócona przez `VirtueMartModelOrders::getOrder()` dla utworzonego zamówienia. Musi zawierać `details` i `BT` z polami `virtuemart_order_id`, `order_number`, `virtuemart_shipmentmethod_id` i `order_status`.
- `string $lockerCode`: kod punktu InPost, na przykład `RSL218`.
- `string $lockerAddress` (opcjonalny, domyślnie pusty ciąg znaków): adres paczkomatu. Może być pusty.

Wyzwalacz korzysta ze standardowego mechanizmu zdarzeń wtyczek VirtueMart. Kod wywołujący musi najpierw zaimportować grupę wtyczek `vmshipment`, bo `vDispatcher::trigger()` w Joomla 4 i 5 nie importuje wtyczek:

```php
vDispatcher::importVMPlugins('vmshipment');
$results = vDispatcher::trigger('plgVmOnStoreParcelLockerForOrder', [$cart, $order, 'RSL218', $lockerAddress]);
$stored  = in_array(true, $results, true);
```

Metoda zwraca następujące wartości:

- `true`: paczkomat jest zapisany dla zamówienia. Wtyczka zwraca tę wartość także przy identycznym ponownym wywołaniu, gdy niczego nie zapisuje drugi raz. Zwraca ją również wtedy, gdy istniejący wiersz zamówienia miał pusty kod paczkomatu (na przykład wiersz zapisany dla zamówienia utworzonego w panelu administracyjnym VirtueMart). Wtyczka uzupełnia wtedy ten wiersz na miejscu.
- `false`: dane wejściowe są nieprawidłowe (brak obiektu `BT` albo identyfikator zamówienia nie jest dodatni), kod paczkomatu jest pusty po oczyszczeniu, dla zamówienia jest już zapisany inny paczkomat (wtyczka go nie nadpisuje i zapisuje konflikt w dzienniku przez `vmError`) albo nie udało się niczego zapisać. Jeśli wiersza wysyłki nie da się zapisać, wtyczka zapisuje paczkomat w historii zamówienia i nadal zwraca `true`. Wynik `false` oznacza, że obie próby się nie udały.
- `null`: nie dotyczy. Metoda dostawy zamówienia nie należy do tej wtyczki albo już nie istnieje.

Joomla pomija wyniki `null` starszych (legacy) odbiorników zdarzeń wtyczek. Dlatego tablica zwrócona przez `vDispatcher::trigger()` zawiera z tej wtyczki tylko wartości `true` lub `false`. Tablica jest pusta, gdy zamówienie nie używa metody dostawy do paczkomatu albo gdy ta wtyczka nie jest zainstalowana lub włączona. W takich przypadkach nic się nie dzieje.

- **Idempotentność:** ponowne wywołanie wyzwalacza dla tego samego zamówienia i kodu paczkomatu jest bezpieczne. Wyzwalacz nigdy nie dodaje drugiego wiersza dla zamówienia, które już ma wiersz.
- **Sesja:** wyzwalacz nigdy nie odczytuje ani nie zapisuje sesji i nigdy nie ustawia w sesji znacznika potwierdzonego zamówienia. Dlatego możesz go bezpiecznie wywołać z anonimowego żądania serwera.
- **Niezaufane dane wejściowe:** wtyczka usuwa znaczniki HTML i znaki sterujące, scala białe znaki i przycina kod do 50 znaków, a adres do 300 znaków. Kod, który wyświetla te wartości, stosuje escaping przy wypisywaniu.
- **Brak metody odczytu:** wtyczka nie udostępnia API do odczytu zapisanego paczkomatu.

## Znane ograniczenia

- **Sprawdzanie kodu w trybie ręcznym:** bez tokenu GeoWidget ręczne pole tekstowe przyjmuje dowolny tekst do 50 znaków (wtyczka usuwa znaczniki HTML i znaki sterujące oraz scala białe znaki). Wtyczka nie sprawdza, czy wpisany kod istnieje w sieci InPost.
- **Brak tokenu CSRF przy wyborze paczkomatu:** przesyłany kod i adres paczkomatu (`parcellocker_<method ID>` i `parcellocker_addr_<method ID>`) nie są chronione tokenem CSRF. Sam VirtueMart 4.8.10 nie sprawdza tokenu, gdy zadania koszyka `updatecart` i `setshipment` zmieniają metodę dostawy lub płatności, więc wtyczka działa tak samo. Klient nadal widzi wybrany paczkomat w koszyku, zanim potwierdzi zamówienie. W trybie mapy kod pochodzi z pola tekstowego tylko do odczytu, które wypełnia mapa (adres pochodzi z ukrytego pola). Dlatego spreparowane żądanie POST może przesłać dowolny tekst do 50 znaków. Wtyczka tylko go oczyszcza i nigdy nie sprawdza go w sieci InPost, tak samo jak w trybie ręcznym.
- **Zakres paczkomatu w sesji:** wtyczka zapisuje dane wybranego paczkomatu w sesji pod kluczami z prefiksem (`plgVmShipmentParcellocker.locker_code`, `plgVmShipmentParcellocker.locker_address`, `plgVmShipmentParcellocker.confirmed_order_id`). Nie ma to znaczenia w sklepach z jedną metodą. Jeśli jednocześnie działa kilka metod dostawy do paczkomatu, wybór paczkomatu zmienia bieżący wybór zapisany w sesji.
- **Jedno środowisko GeoWidget na stronie:** `CustomElementRegistry` przeglądarki pozwala zdefiniować `<inpost-geowidget>` tylko raz w dokumencie. Jeśli na tej samej stronie koszyka opublikujesz metodę ze środowiskiem Produkcja i metodę ze środowiskiem Sandbox, pierwsza otwarta metoda decyduje, które SDK GeoWidget się wczyta. Jeśli druga metoda wskazuje inny host SDK, przeglądarka zapisze ostrzeżenie w konsoli.
- **Język interfejsu GeoWidget:** InPost GeoWidget obsługuje natywnie `pl`, `en` i `uk`. Przy innych językach witryny Joomla (np. `cs-CZ`, `de-DE`, `es-ES`, `fr-FR`, `it-IT`, `nl-NL`, `pt-PT` lub `sk-SK`) mapa używa języka `en`.

## Rozwój i testy

```bash
# Install development tools (PHPStan, PHPCS with the Joomla standard)
composer install

# PHP & JS syntax lint
composer lint
node --check src/media/js/parcellocker.js

# Run offline unit, security, XML & translation test suite
composer test

# Build reproducible installable Joomla ZIP package into dist/
./build/build.sh

# Full quality gate (lint + offline tests + PHPStan level 5 + Joomla PHPCS)
composer check
```

## Zgłaszanie błędów i problemów bezpieczeństwa

- **Błędy i propozycje funkcji:** najpierw sprawdź istniejące zgłoszenia. Potem otwórz nowe zgłoszenie z szablonu [Zgłoszenie błędu](https://github.com/PlayerPL/vm-parcellocker/issues/new?template=bug_report.yml) lub [Propozycja funkcji](https://github.com/PlayerPL/vm-parcellocker/issues/new?template=feature_request.yml). Zgłoszenia bez wymaganych wersji Joomla / VirtueMart / PHP albo bez kroków do odtworzenia problemu dostaną etykietę `needs-info`.
- **Podatności bezpieczeństwa:** **nie** otwieraj publicznego zgłoszenia. Postępuj zgodnie z procedurą prywatnego zgłaszania opisaną w [`SECURITY.md`](SECURITY.md).

## Licencja

Wtyczka jest udostępniona na licencji **GNU General Public License v2.0 only** (`GPL-2.0-only`). Pełny tekst licencji znajdziesz w pliku [`LICENSE`](LICENSE).
