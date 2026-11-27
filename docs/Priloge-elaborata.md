# Priloge elaborata

V splošnih podatkih projekta (`podatki/splosniPodatki.json`) se lahko navede seznam
pdf datotek, ki se pri izdelavi elaborata pripnejo na njegov konec. Deluje enako za
elaborat gradbene fizike (`PuresElaborat*.pdf`) in za elaborat zaščite pred hrupom
(`HrupElaborat*.pdf`). Izkaz (`*Izkaz*.pdf`) ostane brez prilog.

## Vnos

```json
{
    "stavba": { "...": "..." },
    "priloge": [
        "prvadatoteka.pdf",
        "priloge/drugapriponka.pdf"
    ]
}
```

Pravila:

- Poti so relativne glede na mapo `podatki` projekta; podmape so dovoljene.
- Dovoljene so samo pdf datoteke. Datoteka mora obstajati in se začeti z `%PDF-`.
- Absolutne poti in poti navzgor (`..`) so zavrnjene, prav tako datoteke zunaj
  mape `podatki`.
- Priloge se pripnejo v navedenem vrstnem redu, takoj za zadnjo stranjo elaborata.

Seznam se preveri pred izrisom elaborata, zato se napačna pot pokaže takoj in ne
šele po dolgotrajni izdelavi pdf-ja.

## Program za združevanje

Strani se združijo z zunanjim programom. Uporabi se prvi, ki je na voljo v `PATH`:

1. `qpdf` – strani prepiše brez ponovnega kodiranja (priporočeno),
2. `pdftk`,
3. `ghostscript` (`gswin64c`, `gswin32c` ali `gs`) – celoten dokument ponovno
   zapiše, zato se lahko velikost datoteke spremeni.

Pot in vrsto programa je mogoče nastaviti v `config/app.php`:

```php
'PDF' => [
    'merge' => [
        'binary' => 'C:\bin\qpdf\bin\qpdf.exe',
        'engine' => 'qpdf',
    ],
],
```

Če ni na voljo nobenega od teh programov in so priloge navedene, izdelava elaborata
javi napako z navodilom za namestitev.
