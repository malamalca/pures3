# Izračun gradbene fizike in zaščite pred hrupom

[![CI](https://github.com/malamalca/pures3/actions/workflows/ci.yml/badge.svg)](https://github.com/malamalca/pures3/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/malamalca/pures3/branch/main/graph/badge.svg?token=RBTZLQY5Z2)](https://codecov.io/gh/malamalca/pures3)
[![Software License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%207-brightgreen.svg?style=flat-square)](https://github.com/phpstan/phpstan)

Projekt je PHP aplikacija za izračun:
1. gradbene fizike po PURES 3 pravilniku,
2. zaščite pred hrupom po Pravilniku o zaščiti pred hrupom

## NOVO - Energijske kartice

![Energijske kartice](https://github.com/malamalca/pures3/blob/1f34d5514117c985e1f841e68ea164e1963e6686/images/kartice.png)

## Namestitev aplikacije v sistemu Windows

1. Prenesite [PHP za Windows](https://windows.php.net/download/) različice 8.2 ali novejše iz veje 8.x.
2. Datoteko ZIP razširite v mapo `C:\php`. V `php.ini` omogočite razširitve `curl`, `mbstring`, `openssl`, `intl` in `gd`.
3. Zaženite ukazno vrstico (tipka "Win"+R, vpišete `cmd` in "Enter")
4. PHP dodajte v seznam privzetih poti z ukazom `setx path "%path%;C:\php\"`
5. Prenesite in namestite [Composer](https://getcomposer.org/Composer-Setup.exe).
6. Namestite Pures 3 z ukazom `composer create-project --no-dev malamalca/pures3`.

Pri nadgradnji na v2.0 zaženite `composer update --no-dev`. Composer ob namestitvi ali posodobitvi prenese in pripravi pisave za TCPDF 7. Če ste namestili odvisnosti brez skript, zaženite še `composer pdf-fonts`.

## Uporaba

Projekti za izračun gradbene fizike se nahajajo v podmapi `/projects`. Privzeto je v aplikaciji že vključen testni projekt v podmapi `/projects/Pures/TestniProjekt`.

Analizo projekta se izvede iz ukazne vrstice z ukazom:
```
bin/pures IzracunProjekta TestniProjekt
```

Po preračunu se izkaz gradbene fizike shrani v podmapo /projects/TestniProjekt/pdf/izkaz.pdf


## Skladnost s TSG 004

Skladnos s TSG je opisana v [ločeni datoteki](docs/TSG-1-004-skladnost.md).

## Skladnost z validacijskimi testi iz TSG

Skladnost z validacijskimi testi je opisana v [ločeni datoteki](docs/TSG-1-004-validacijski-testi.md)

## Podajanje oken in vrat

Načini podajanja oken in vrat (delež okvirja, mere stekla, zunanja mera) so opisani v [ločeni datoteki](docs/Okna-vnos-podatkov.md).

## Podajanje fotovoltaike

Načini podajanja fotonapetostnih sistemov (na stavbi, na isti transformatorski postaji, oddaljeni z lastniškim deležem), faktor ujemanja f<sub>match</sub> in k<sub>exp</sub> so opisani v [ločeni datoteki](docs/Fotovoltaika-vnos-podatkov.md).

## Soproizvodnja toplote in električne energije (SPTE)

SPTE še ni podprt. Predlog zasnove (TSG-1-004 t. 10.11, PURES-3 14. člen) je v [ločeni datoteki](docs/SPTE-zasnova.md).
