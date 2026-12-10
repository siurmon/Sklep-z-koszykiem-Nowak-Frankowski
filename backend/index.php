<?php

require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Kazdy endpoint zwraca JSON i odpowiedni kod HTTP.
function odpowiedz($dane, $kod = 200) {
    http_response_code($kod);
    echo json_encode($dane, JSON_UNESCAPED_UNICODE);
    exit;
}

// Odczyt danych z formularzy wysylanych jako JSON.
function pobierzDane() {
    $dane = json_decode(file_get_contents('php://input'), true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($dane) || array_is_list($dane)) {
        odpowiedz(['blad' => 'Podaj poprawny obiekt JSON.'], 400);
    }

    return $dane;
}

// Wspolna walidacja nazwy i ceny dla POST oraz PUT.
function sprawdzProdukt($dane) {
    $nazwa = is_string($dane['nazwa'] ?? null) ? trim($dane['nazwa']) : '';
    $cena = $dane['cena'] ?? null;

    if ($nazwa === '' || !preg_match('/^.{1,100}$/us', $nazwa) ||
        (!is_int($cena) && !is_float($cena)) || !is_finite((float) $cena) ||
        $cena < 0 || $cena > 99999999.99) {
        odpowiedz(['blad' => 'Podaj nazwę (1-100 znaków) i poprawną cenę od 0 do 99999999.99.'], 400);
    }

    return [$nazwa, round($cena, 2)];
}

// PHP potrzebuje rzutowania, bo PostgreSQL zwraca liczby jako tekst.
function poprawTypyProduktu($produkt) {
    $produkt['id'] = (int) $produkt['id'];
    $produkt['cena'] = (float) $produkt['cena'];
    return $produkt;
}

$adres = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$metoda = $_SERVER['REQUEST_METHOD'];

// Endpoint zycia aplikacji: baza NIE jest tu sprawdzana.
if ($adres === '/health' && $metoda === 'GET') {
    odpowiedz(['status' => 'ok']);
}

// Osobno sprawdzamy PHP i baze, aby pokazac trzy stany na stronie.
if ($adres === '/api/status' && $metoda === 'GET') {
    try {
        $baza = polaczZBaza();
        $baza->query('SELECT 1');
        odpowiedz(['backend' => true, 'database' => true]);
    } catch (PDOException $blad) {
        error_log($blad->getMessage());
        odpowiedz(['backend' => true, 'database' => false]);
    }
}

try {
    // GET /api/produkty - wszystkie produkty.
    if ($adres === '/api/produkty' && $metoda === 'GET') {
        $baza = polaczZBaza();
        $produkty = $baza->query('SELECT id, nazwa, cena FROM produkty ORDER BY id')
                        ->fetchAll(PDO::FETCH_ASSOC);
        $wynik = [];
        foreach ($produkty as $produkt) {
            $wynik[] = poprawTypyProduktu($produkt);
        }
        odpowiedz($wynik);
    }

    // GET /api/produkty/1 - jeden produkt.
    if ($metoda === 'GET' && preg_match('#^/api/produkty/([0-9]+)$#', $adres, $pasuje)) {
        $baza = polaczZBaza();
        $zapytanie = $baza->prepare('SELECT id, nazwa, cena FROM produkty WHERE id = ?');
        $zapytanie->execute([(int) $pasuje[1]]);
        $produkt = $zapytanie->fetch(PDO::FETCH_ASSOC);
        if (!$produkt) {
            odpowiedz(['blad' => 'Produkt nie istnieje.'], 404);
        }
        odpowiedz(poprawTypyProduktu($produkt));
    }

    // POST /api/produkty - dodanie produktu.
    if ($adres === '/api/produkty' && $metoda === 'POST') {
        [$nazwa, $cena] = sprawdzProdukt(pobierzDane());
        $baza = polaczZBaza();
        $zapytanie = $baza->prepare('INSERT INTO produkty (nazwa, cena) VALUES (?, ?) RETURNING id');
        $zapytanie->execute([$nazwa, $cena]);
        // KM3: w przyszlosci mozna tutaj zapisac historie dodania.
        odpowiedz(['id' => (int) $zapytanie->fetchColumn(), 'wiadomosc' => 'Produkt dodany.'], 201);
    }

    // PUT /api/produkty/1 - zmiana nazwy i ceny produktu.
    if ($metoda === 'PUT' && preg_match('#^/api/produkty/([0-9]+)$#', $adres, $pasuje)) {
        [$nazwa, $cena] = sprawdzProdukt(pobierzDane());
        $baza = polaczZBaza();
        $zapytanie = $baza->prepare('UPDATE produkty SET nazwa = ?, cena = ? WHERE id = ?');
        $zapytanie->execute([$nazwa, $cena, (int) $pasuje[1]]);
        if ($zapytanie->rowCount() === 0) {
            odpowiedz(['blad' => 'Produkt nie istnieje.'], 404);
        }
        // KM3: w przyszlosci mozna tutaj zapisac historie edycji.
        odpowiedz(['wiadomosc' => 'Produkt zmieniony.']);
    }

    // DELETE /api/produkty/1 - usuniecie produktu.
    if ($metoda === 'DELETE' && preg_match('#^/api/produkty/([0-9]+)$#', $adres, $pasuje)) {
        $baza = polaczZBaza();
        $zapytanie = $baza->prepare('DELETE FROM produkty WHERE id = ?');
        $zapytanie->execute([(int) $pasuje[1]]);
        if ($zapytanie->rowCount() === 0) {
            odpowiedz(['blad' => 'Produkt nie istnieje.'], 404);
        }
        // KM3: tutaj pozniej mozna dodac archiwizacje zamiast DELETE.
        odpowiedz(['wiadomosc' => 'Produkt usunięty.']);
    }

    // GET /api/koszyk - produkty w koszyku i ich laczna cena.
    if ($adres === '/api/koszyk' && $metoda === 'GET') {
        $baza = polaczZBaza();
        $wiersze = $baza->query('SELECT p.id, p.nazwa, p.cena, k.ilosc, p.cena * k.ilosc AS suma
                                FROM koszyk k JOIN produkty p ON k.id_produktu = p.id ORDER BY p.id')
                        ->fetchAll(PDO::FETCH_ASSOC);
        $wynik = [];
        $razem = 0;
        foreach ($wiersze as $wiersz) {
            $wiersz = poprawTypyProduktu($wiersz);
            $wiersz['ilosc'] = (int) $wiersz['ilosc'];
            $wiersz['suma'] = (float) $wiersz['suma'];
            $razem += $wiersz['suma'];
            $wynik[] = $wiersz;
        }
        odpowiedz(['produkty' => $wynik, 'razem' => round($razem, 2)]);
    }

    // POST /api/koszyk - dodanie jednej sztuki produktu.
    if ($adres === '/api/koszyk' && $metoda === 'POST') {
        $dane = pobierzDane();
        $id = $dane['id_produktu'] ?? null;
        if (!is_int($id) || $id < 1) {
            odpowiedz(['blad' => 'Podaj dodatni numer produktu.'], 400);
        }

        $baza = polaczZBaza();
        $zapytanie = $baza->prepare('SELECT id FROM produkty WHERE id = ?');
        $zapytanie->execute([$id]);
        if (!$zapytanie->fetch()) {
            odpowiedz(['blad' => 'Produkt nie istnieje.'], 404);
        }

        $zapytanie = $baza->prepare('INSERT INTO koszyk (id_produktu, ilosc) VALUES (?, 1)
                                    ON CONFLICT (id_produktu) DO UPDATE SET ilosc = koszyk.ilosc + 1');
        $zapytanie->execute([$id]);
        odpowiedz(['wiadomosc' => 'Dodano do koszyka.']);
    }

    // DELETE /api/koszyk/1 - usuniecie pozycji koszyka.
    if ($metoda === 'DELETE' && preg_match('#^/api/koszyk/([0-9]+)$#', $adres, $pasuje)) {
        $baza = polaczZBaza();
        $zapytanie = $baza->prepare('DELETE FROM koszyk WHERE id_produktu = ?');
        $zapytanie->execute([(int) $pasuje[1]]);
        if ($zapytanie->rowCount() === 0) {
            odpowiedz(['blad' => 'Nie ma takiego produktu w koszyku.'], 404);
        }
        odpowiedz(['wiadomosc' => 'Usunięto z koszyka.']);
    }

    odpowiedz(['blad' => 'Nie ma takiego endpointu.'], 404);
} catch (PDOException $blad) {
    error_log($blad->getMessage());
    odpowiedz(['blad' => 'Baza danych jest niedostępna.'], 503);
}
