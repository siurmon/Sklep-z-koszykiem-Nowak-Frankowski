-- Dwie powiazane tabele: produkt moze znajdowac sie w koszyku.
CREATE TABLE produkty (
    id SERIAL PRIMARY KEY,
    nazwa VARCHAR(100) NOT NULL,
    cena NUMERIC(10, 2) NOT NULL CHECK (cena >= 0)
);

CREATE TABLE koszyk (
    id_produktu INTEGER PRIMARY KEY REFERENCES produkty(id) ON DELETE CASCADE,
    ilosc INTEGER NOT NULL CHECK (ilosc > 0)
);

-- Przykladowe dane startowe do pokazania na zaliczeniu.
INSERT INTO produkty (nazwa, cena) VALUES
    ('Koszulka', 39.99),
    ('Kubek', 19.99),
    ('Dlugopis', 4.50),
    ('Zeszyt', 12.00),
    ('Plecak', 99.90);

INSERT INTO koszyk (id_produktu, ilosc) VALUES
    (2, 1),
    (3, 2);
