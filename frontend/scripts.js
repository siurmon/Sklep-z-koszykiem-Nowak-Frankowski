// Krotki zapis do pobierania elementu ze strony.
function pole(id) {
    return document.getElementById(id);
}

// Wszystkie dane przychodza TYLKO z API PHP.
async function api(adres, opcje = {}) {
    let odpowiedz;
    try {
        odpowiedz = await fetch(adres, {cache: 'no-store', ...opcje});
    } catch {
        throw new Error('Backend nie odpowiada.');
    }

    // Gdy PHP jest wylaczone, Nginx moze odeslac HTML z bledem 502.
    // Nie probujemy parsowac HTML jako JSON.
    if (!(odpowiedz.headers.get('content-type') || '').includes('application/json')) {
        throw new Error('Backend nie działa lub nie odpowiada poprawnie.');
    }

    let dane;
    try {
        dane = await odpowiedz.json();
    } catch {
        throw new Error('Backend zwrócił niepoprawne dane.');
    }

    if (!odpowiedz.ok) {
        throw new Error(dane.blad || 'Nie udało się wykonać operacji.');
    }
    return dane;
}

// Dwa osobne widoki, tak jak w wymaganiach KM2.
function pokazWidok(nazwa) {
    pole('widok_produkty').hidden = nazwa !== 'produkty';
    pole('widok_koszyk').hidden = nazwa !== 'koszyk';
    pole('przycisk_produkty').classList.toggle('aktywna', nazwa === 'produkty');
    pole('przycisk_koszyk').classList.toggle('aktywna', nazwa === 'koszyk');
}

pole('przycisk_produkty').onclick = () => pokazWidok('produkty');
pole('przycisk_koszyk').onclick = () => pokazWidok('koszyk');

function ustawStatus(id, tekst, stan) {
    pole(id).textContent = tekst;
    pole(id).className = 'status ' + stan;
}

function pokazStatus(wynik) {
    if (wynik.status === 'rejected') {
        ustawStatus('wynik_backend', 'Backend nie działa', 'blad');
        ustawStatus('wynik_db', 'Nie można odczytać stanu bazy danych', 'nieznany');
    } else {
        ustawStatus('wynik_backend', 'Backend działa', 'ok');
        if (wynik.value.database) {
            ustawStatus('wynik_db', 'Baza danych działa', 'ok');
        } else {
            ustawStatus('wynik_db', 'Baza danych nie działa', 'blad');
        }
    }
}

function pokazBlad(id, blad) {
    pole(id).textContent = blad;
    pole(id).className = 'komunikat_bledu';
}

function pokazProdukty(wynik) {
    if (wynik.status === 'rejected') {
        pokazBlad('produkty', 'Nie można wczytać produktów. ' + wynik.reason.message);
        return;
    }

    const miejsce = pole('produkty');
    miejsce.className = '';
    miejsce.replaceChildren();
    const produkty = wynik.value;
    if (produkty.length === 0) miejsce.textContent = 'Brak produktów.';

    for (const produkt of produkty) {
        const wiersz = document.createElement('div');
        wiersz.className = 'wiersz';
        const tekst = document.createElement('span');
        tekst.textContent = produkt.nazwa + ' — ' + Number(produkt.cena).toFixed(2) + ' zł';
        const przycisk = document.createElement('button');
        przycisk.textContent = 'Do koszyka';
        przycisk.onclick = () => dodajDoKoszyka(produkt.id);
        wiersz.append(tekst, przycisk);
        miejsce.append(wiersz);
    }
}

function pokazKoszyk(wynik) {
    if (wynik.status === 'rejected') {
        pokazBlad('koszyk', 'Nie można wczytać koszyka. ' + wynik.reason.message);
        pole('razem').textContent = '--';
        return;
    }

    const miejsce = pole('koszyk');
    miejsce.className = '';
    miejsce.replaceChildren();
    const koszyk = wynik.value;
    if (koszyk.produkty.length === 0) miejsce.textContent = 'Koszyk jest pusty.';

    for (const produkt of koszyk.produkty) {
        const wiersz = document.createElement('div');
        wiersz.className = 'wiersz';
        const tekst = document.createElement('span');
        tekst.textContent = produkt.nazwa + ' × ' + produkt.ilosc + ' — ' + Number(produkt.suma).toFixed(2) + ' zł';
        const przycisk = document.createElement('button');
        przycisk.textContent = 'Usuń';
        przycisk.onclick = () => usunZKoszyka(produkt.id);
        wiersz.append(tekst, przycisk);
        miejsce.append(wiersz);
    }
    pole('razem').textContent = Number(koszyk.razem).toFixed(2);
}

// Zapytania startuja rownolegle, ale wyniki pokazujemy razem.
async function odswiezWszystko() {
    const przycisk = pole('odswiez');
    przycisk.disabled = true;
    przycisk.textContent = 'Sprawdzanie...';
    pole('czas_statusu').textContent = 'Pobieranie danych...';

    try {
        const [status, produkty, koszyk] = await Promise.allSettled([
            api('/api/status'),
            api('/api/produkty'),
            api('/api/koszyk')
        ]);
        pokazStatus(status);
        pokazProdukty(produkty);
        pokazKoszyk(koszyk);
        pole('czas_statusu').textContent = 'Ostatnie sprawdzenie: ' + new Date().toLocaleTimeString('pl-PL');
    } finally {
        przycisk.disabled = false;
        przycisk.textContent = 'Odśwież status';
    }
}

async function dodajDoKoszyka(id) {
    try {
        await api('/api/koszyk', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id_produktu: id})
        });
        pole('komunikat').textContent = 'Dodano do koszyka.';
        await odswiezWszystko();
    } catch (blad) {
        pole('komunikat').textContent = blad.message;
    }
}

async function usunZKoszyka(id) {
    try {
        await api('/api/koszyk/' + id, {method: 'DELETE'});
        pole('komunikat').textContent = 'Usunięto z koszyka.';
        await odswiezWszystko();
    } catch (blad) {
        pole('komunikat').textContent = blad.message;
    }
}

pole('formularz').onsubmit = async function (zdarzenie) {
    zdarzenie.preventDefault();
    try {
        await api('/api/produkty', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({nazwa: pole('nazwa').value, cena: Number(pole('cena').value)})
        });
        this.reset();
        pole('komunikat').textContent = 'Produkt dodany.';
        await odswiezWszystko();
    } catch (blad) {
        pole('komunikat').textContent = blad.message;
    }
};

pole('odswiez').onclick = odswiezWszystko;
odswiezWszystko();
