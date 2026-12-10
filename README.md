# Sklep internetowy – projekt KM1 + KM2

Prosty sklep z koszykiem napisany w **PHP, JavaScript, HTML, CSS i PostgreSQL**. Całość uruchamia **Docker Compose**.

## 1. Szybkie uruchomienie

Wystarczy Docker Desktop (uruchomiony) i terminal w katalogu z `compose.yaml`:

```powershell
docker compose up -d --build
```

Strona: **http://localhost:8080**

Nie trzeba ręcznie tworzyć tabel ani użytkownika: przy pierwszym uruchomieniu pustej bazy PostgreSQL wykona `db/init.sql`.
Plik `.env` **nie jest wymagany**, ponieważ `compose.yaml` ma wartości domyślne. Opcjonalnie skopiuj `.env.example` do `.env`, jeżeli chcesz zmienić port albo dane logowania.

Przydatne komendy:

```powershell
docker compose ps                 # status trzech uslug
docker compose logs backend       # logi PHP
docker compose logs db            # logi PostgreSQL
docker compose down               # wylaczenie (dane bazy zostaja)
```

Jeżeli uruchamiałeś poprzednią wersję na **tym samym** wolumenie, inicjalizacja SQL nie wykona się drugi raz. Wtedy – **tylko gdy nie potrzebujesz starych danych** – wykonaj:

```powershell
docker compose down -v
docker compose up -d --build
```

**Uwaga:** `down -v` usuwa bazę wraz z jej danymi. Przy zmianie danych użytkownika/hasła w już istniejącej bazie też trzeba pamiętać, że sama zmiana `.env` nie zmienia automatycznie użytkowników PostgreSQL.

## 2. Jak działa projekt?

```text
Przeglądarka (http://localhost:8080)
        |
        v
frontend - Nginx + HTML/CSS/JS (wlasny Dockerfile)
        |
        | żądania /api/... - JSON
        v
backend - PHP (wlasny Dockerfile, port 8000 tylko wewnatrz Docker)
        |
        | PDO / SQL
        v
db - PostgreSQL (oficjalny obraz postgres:17-alpine)
        |
        v
nazwany wolumen dane_bazy
```

- **Frontend:** `frontend/index.html`, `style.css`, `scripts.js`, `nginx.conf`, `Dockerfile`.
- **Backend:** `backend/index.php` (endpointy i walidacja), `backend/db.php` (polaczenie przez PDO), `Dockerfile`.
- **Baza:** `db/init.sql` (tabele i przykladowe dane).
- **Compose:** `compose.yaml` (3 uslugi, siec, wolumen, healthchecki, zaleznosci).
- JavaScript **nie polaczy sie bezposrednio z baza**. Zawsze wysyla zapytania `fetch()` do backendu PHP.
- **Port 5432 PostgreSQL nie jest wystawiony na komputer hosta.** Baza jest dostepna tylko w sieci Compose, przez nazwe `db`.

## 3. Baza danych (KM2)

W `db/init.sql` sa **dwie tabele powiazane kluczem obcym**:

- `produkty`: `id`, `nazwa`, `cena`.
- `koszyk`: `id_produktu` (PK oraz FK -> `produkty.id`) i `ilosc`.

Jeden produkt moze miec jedna pozycje w demonstracyjnym, wspolnym koszyku. Ponowne dodanie produktu zwieksza ilosc. `ON DELETE CASCADE` usuwa tez pozycje koszyka po usunieciu produktu z bazy.

Skrypt `init.sql` tworzy obie tabele oraz dodaje 5 produktow i 2 pozycje koszyka **tylko podczas pierwszej inicjalizacji pustego wolumenu**.

Aby obejrzec tabele (bez publikowania portu bazy):

```powershell
docker compose exec db psql -U sklep -d sklep -c "SELECT * FROM produkty;"
docker compose exec db psql -U sklep -d sklep -c "SELECT * FROM koszyk;"
```

Gdy zmienisz `DB_USER` albo `DB_NAME` w `.env`, podmien tez te dwie wartosci w powyzszych komendach.

## 4. Dwa widoki frontendu (KM2)

W aplikacji sa przyciski:

1. **Produkty:** wyswietlanie produktow, dodawanie nowego produktu i przycisk „Do koszyka”.
2. **Koszyk:** lista wybranych produktow, ilosci, suma oraz przycisk „Usuń”.

Oba widoki sa w jednym prostym pliku HTML i przelaczane przez JS (`hidden`). Nie ma frameworka ani osobnego serwera frontendu poza Nginx.

Panel **Status aplikacji** pozostaje widoczny na obu ekranach. Odświeżanie odpytuje trzy endpointy naraz przez `Promise.allSettled()`, a potem wyswietla wyniki jednoczesnie.

## 5. Endpointy i format JSON (KM1)

Wszystkie endpointy API zwracaja JSON. Dla zapytan `POST` i `PUT` wysylamy `Content-Type: application/json`.

| Metoda | Endpoint | Dzialanie | Kod powodzenia |
|---|---|---|---|
| GET | `/health` | Czy backend PHP dziala (bez sprawdzania bazy) | 200 |
| GET | `/api/status` | Status backendu i bazy | 200 |
| GET | `/api/produkty` | Lista produktow | 200 |
| GET | `/api/produkty/1` | Jeden produkt | 200 |
| POST | `/api/produkty` | Dodanie produktu | 201 |
| PUT | `/api/produkty/1` | Zmiana nazwy i ceny produktu | 200 |
| DELETE | `/api/produkty/1` | Usuniecie produktu | 200 |
| GET | `/api/koszyk` | Zawartosc koszyka i suma | 200 |
| POST | `/api/koszyk` | Dodanie jednej sztuki do koszyka | 200 |
| DELETE | `/api/koszyk/1` | Usuniecie pozycji koszyka | 200 |

### Przykladowe odpowiedzi JSON

`GET /health`:

```json
{"status":"ok"}
```

`GET /api/status` (obie uslugi dzialaja):

```json
{"backend":true,"database":true}
```

`GET /api/status` (PHP dziala, baza wylaczona):

```json
{"backend":true,"database":false}
```

`GET /api/produkty`:

```json
[
  {"id":1,"nazwa":"Koszulka","cena":39.99},
  {"id":2,"nazwa":"Kubek","cena":19.99}
]
```

`GET /api/produkty/1`:

```json
{"id":1,"nazwa":"Koszulka","cena":39.99}
```

`POST /api/produkty` - wysylane dane:

```json
{"nazwa":"Nowy kubek","cena":25.50}
```

Odpowiedz `201 Created`:

```json
{"id":6,"wiadomosc":"Produkt dodany."}
```

`PUT /api/produkty/1` - wysylane dane (obie wartosci wymagane):

```json
{"nazwa":"Koszulka czarna","cena":49.99}
```

Odpowiedz:

```json
{"wiadomosc":"Produkt zmieniony."}
```

`POST /api/koszyk` - wysylane dane:

```json
{"id_produktu":1}
```

`GET /api/koszyk` - przykladowa odpowiedz:

```json
{
  "produkty": [
    {"id":2,"nazwa":"Kubek","cena":19.99,"ilosc":1,"suma":19.99},
    {"id":3,"nazwa":"Dlugopis","cena":4.5,"ilosc":2,"suma":9}
  ],
  "razem":29.99
}
```

Operacje `DELETE` nie potrzebuja tresci zadania. Zwracaja komunikat JSON, np.:

```json
{"wiadomosc":"Usunięto z koszyka."}
```

### Walidacja i bledy

- **400 Bad Request:** pusty/niepoprawny JSON, zla nazwa/cena, niepoprawne `id_produktu`.
- **404 Not Found:** nie ma produktu, nie ma pozycji w koszyku albo nie ma takiego endpointu.
- **503 Service Unavailable:** backend dziala, ale nie moze skontaktowac sie z baza przy wykonywaniu operacji SQL.
- Gdy backend nie dziala, Nginx moze zwrocic **502 Bad Gateway** jako HTML. Frontend wykrywa to i wyswietla normalny komunikat zamiast bledu `Unexpected token '<'`.

Przyklad bledu 400:

```json
{"blad":"Podaj nazwę (1-100 znaków) i poprawną cenę od 0 do 99999999.99."}
```

Przyklad bledu 404:

```json
{"blad":"Produkt nie istnieje."}
```

## 6. Reczne sprawdzenie API (PowerShell)

W konsoli PowerShell mozna uzyc tych komend (na komputerze, gdzie dziala Docker):

```powershell
# GET - lista i pojedynczy produkt
Invoke-RestMethod http://localhost:8080/api/produkty
Invoke-RestMethod http://localhost:8080/api/produkty/1

# POST - nowy produkt
Invoke-RestMethod http://localhost:8080/api/produkty -Method Post -ContentType 'application/json' -Body '{"nazwa":"Notes","cena":15.5}'

# PUT - aktualizacja produktu
Invoke-RestMethod http://localhost:8080/api/produkty/1 -Method Put -ContentType 'application/json' -Body '{"nazwa":"Koszulka XL","cena":59.99}'

# POST - dodanie do koszyka
Invoke-RestMethod http://localhost:8080/api/koszyk -Method Post -ContentType 'application/json' -Body '{"id_produktu":1}'

# DELETE - usuniecie z koszyka
Invoke-RestMethod http://localhost:8080/api/koszyk/1 -Method Delete

# 400 - brak nazwy i ceny
curl.exe -i -X POST http://localhost:8080/api/produkty -H "Content-Type: application/json" --data-raw '{}'

# 404 - produkt nie istnieje
curl.exe -i http://localhost:8080/api/produkty/999999
```

Odpowiedzi `curl.exe -i` pokazuja rowniez status HTTP. W PowerShell `Invoke-RestMethod` moze zglosic wyjatek dla 400/404, wiec do podgladu takich bledow wygodniejsze jest `curl.exe`.

## 7. Jak pokazac trzy stany aplikacji?

1. Normalnie wlaczone kontenery: **Backend dziala** / **Baza danych dziala**.
2. `docker compose stop db`, a potem na stronie **Odswiez status**: **Backend dziala** / **Baza danych nie dziala**.
3. `docker compose start db` (zaczekaj, az baza bedzie gotowa), nastepnie `docker compose stop backend` i **Odswiez status**: **Backend nie dziala** / **Nie mozna odczytac stanu bazy danych**.
4. Przywroc uslugi: `docker compose start backend` i **Odswiez status**.

W widokach produktow i koszyka zamiast technicznych bledow JSON pojawia sie komunikat, ze nie mozna pobrac danych.

`/health` sprawdza **tylko backend**, dlatego backend moze miec status `healthy` nawet po zatrzymaniu bazy. To zamierzone: aplikacja ma rozrozniac awarie PHP od awarii PostgreSQL.

## 8. Healthcheck i konfiguracja

- **DB:** sprawdzenie `SELECT 1` z poprawnym uzytkownikiem i haslem.
- **Backend:** healthcheck w Compose odpytuje `http://127.0.0.1:8000/health`.
- **Frontend:** `depends_on: backend: condition: service_healthy`.
- **Backend:** `depends_on: db: condition: service_healthy`.
- **Zmienne srodowiskowe:** `FRONTEND_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` (z `.env` lub domyslne z Compose). PHP dodatkowo otrzymuje `DB_HOST=db` i `DB_PORT=5432`.

Backend nie wystawia portu na hosta; dostep do API odbywa sie przez Nginx na `localhost:8080`.

## 9. Sprawdzenie wymagan

| Wymaganie | Gdzie jest |
|---|---|
| GET pojedynczy/lista, POST, PUT, DELETE | `backend/index.php` |
| JSON, walidacja 400, zasob 404 | `backend/index.php` + sekcja 5 README |
| `/health` | `backend/index.php` |
| Healthcheck Compose i `service_healthy` | `compose.yaml` |
| Konfiguracja przez zmienne | `compose.yaml`, `.env.example`, `backend/db.php` |
| Oficjalny obraz bazy | `compose.yaml` (`postgres:17-alpine`) |
| Trwale dane na nazwanym wolumenie | `compose.yaml` (`dane_bazy`) |
| 2 powiazane tabele i dane startowe | `db/init.sql` |
| Brak portu DB dla hosta | `compose.yaml` - przy `db` nie ma `ports` |
| 2 widoki frontendu | `frontend/index.html` + `scripts.js` |
| Frontend komunikuje sie tylko z backendem | `frontend/scripts.js` (`fetch('/api/...')`) |
| Wlasny Dockerfile frontendu | `frontend/Dockerfile` |

## 10. Co dopiero w KM3?

**Nie implementowalismy KM3.** W kodzie backendu sa komentarze w miejscach, w ktorych pozniej latwo dodac historie operacji.

W przyszlosci do zrobienia: tabela historii zmian, autor/data modyfikacji, endpoint historii produktu, widok historii, opcjonalne miekkie usuwanie i testy automatyczne. Trzeba wtedy dopilnowac, zeby historia i modyfikacja danych zapisywaly sie w **jednej transakcji SQL**. Nie ma jeszcze tych funkcji ani testow, bo sa wymagane dopiero na KM3.

---

Projekt szkolny; serwer PHP `php -S` jest tylko do pracy lokalnej, nie do wdrozenia produkcyjnego.
