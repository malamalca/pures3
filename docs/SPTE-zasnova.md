# Soproizvodnja toplote in električne energije (SPTE) – zasnova

Status: **predlog, ni implementirano**. Dokument opisuje, kako bi SPTE dodali v
PHPures skladno s PURES-3 in TSG-1-004:2022.

Povezani dokumenti: [Fotovoltaika-vnos-podatkov.md](Fotovoltaika-vnos-podatkov.md),
[ROVE-kompenzacijski-faktor.md](ROVE-kompenzacijski-faktor.md).

---

## Pravna in strokovna podlaga

| Vir | Vsebina |
|---|---|
| PURES-3, 14. člen (1) | SPTE na neobnovljive energente se šteje za tehnologijo OVE **v deležu toplote**, ki jo proizvede. |
| PURES-3, 14. člen (2), 3. alineja | SPTE v bližini stavbe: ROVE se določi s proizvedeno toploto in električno energijo, če je energent obnovljiv, oziroma samo s toploto, če je neobnovljiv. |
| PURES-3, 14. člen (2), 1. alineja | Daljinsko ogrevanje ali hlajenje: ROVE tudi iz deleža SPTE, ki ga zagotavlja daljinski sistem. |
| PURES-3, Priloga 1, tabela 1 | Faktorji f<sub>Pnren</sub>, f<sub>Pren</sub>, f<sub>Ptot</sub> in k<sub>CO2</sub>: vrstice »SPTE v stavbi«, »SPTE na biomaso«, »energijsko učinkovito daljinsko ogrevanje in SPTE na fosilna goriva v bližini stavbe«. Besedilo PDF je ob izvozu razbito; vrednosti je treba preveriti na izvirni tabeli. |
| PURES-3, Priloga 1, tabela 13 | k<sub>exp</sub> za oddano toploto 1,0 in za električno energijo 0,8 od 1. 1. 2026. |
| PURES-3, Priloga 1, tabela 14 | Prioriteta rabe tehnologij OVE (toplota iz SPTE v stavbi, SPTE z OVE gorivi …). |
| TSG-1-004:2022, t. 10.11 (str. 117) | Vgrajeni sistemi mCHP (≤ 50 kW<sub>e</sub>). Poenostavljena metoda po SIST EN 15316-4-4. |
| TSG-1-004:2022, t. 9.2, 9.3 | Koraka A in B, faktor ujemanja f<sub>match,m</sub> za proizvedeno električno energijo. |

### TSG t. 10.11 – bistvo metode

- **(2)** Lastnosti mCHP: η<sub>th,CHP100</sub>, η<sub>el,CHP100</sub> pri P<sub>th,CHP100</sub>.
  - Toplotna moč v koraku (t, m) je enaka potrebni toploti za oskrbo stavbe:
    Q<sub>H/W/C,gen,out</sub> = Q<sub>H/W/C,dis,in</sub>.
  - Električna moč se linearno interpolira med 0 in η<sub>el,CHP100</sub> pri P<sub>th,CHP100</sub>.
  - Tipične vrednosti (SIST EN 15316-4-4, tab. B.2):

| Tip | η<sub>tot</sub> | η<sub>th</sub> | η<sub>el</sub> |
|---|---|---|---|
| plinski motor | 0,90 | 0,60 | 0,30 |
| dizelski motor | 0,95 | 0,60 | 0,35 |
| mikro turbina | 0,95 | 0,65 | 0,30 |

- **(3)** Plinasta obnovljiva ali fosilna goriva:
  - proizvedena toplota: f<sub>Pren</sub> = 1, f<sub>Pnren</sub> = 0, f<sub>Ptot</sub> = 1;
  - proizvedena električna energija: faktorji iz tabele 1 za uporabljeni energent;
  - oddana električna energija: f<sub>Ptot</sub> električne energije v omrežju.
- **(4)** Obnovljiv energent (vodik, biometan): za proizvedeno in na stavbi porabljeno električno energijo velja f<sub>Pren</sub> = 1, f<sub>Pnren</sub> = 0, f<sub>Ptot</sub> = 1.

## Obstoječa arhitektura PHPures (izhodišče)

- Generatorji OHT: `GeneratorFactory` → `Kotel`, toplotne črpalke, `ElektricniGrelnik`, `SolarniPaneli` …
  Abstraktni `Generator` zahteva `toplotneIzgube()`, `potrebnaElektricnaEnergija()` in `obnovljivaEnergija()`.
  Ima tudi `delezPokrivanjaEnegije` in `nepokritaEnergija`, kar omogoča dodatni generator.
- Energent sistema je na ravni OHT sistema (`energent`), npr. `zemeljskiPlin`.
- Proizvodnja električne energije obstaja le v `FotonapetostniSistem`: mesečna proizvodnja, f<sub>match,m</sub>,
  porabljena in oddana energija. `IzracunTSS` ga izračuna **po** OHT, z vsoto električne energije vseh con.
- Bilanca stavbe: `ManjzahtevnaStavba::analizaTSS()`, ki bere `energijaPoEnergentih`,
  `proizvedenaEnergijaPoEnergentih` in `oddanaEnergijaPoEnergentih` (korak A/B, ROVE, k<sub>exp</sub>).

## Predlagana zasnova

### 1. faza – generator SPTE (toplota, gorivo, proizvedena elektrika)

Nov generator `vrsta: "SPTE"` (razred `Generatorji/SPTE.php`) v `GeneratorFactory`:

```json
{
    "id": "CHP",
    "vrsta": "SPTE",
    "tip": "plinskiMotor",
    "nazivnaMoc": 12,
    "izkoristekToplotni": 0.6,
    "izkoristekElektricni": 0.3,
    "delezPokrivanjaEnegije": 0.7,
    "lokacija": "stavba"
}
```

- `tip`: `plinskiMotor`, `dizelskiMotor`, `mikroTurbina`, `stirling`, `gorilnaCelicaPEM`, `gorilnaCelicaSOFC`, `ORC`.
  Če izkoristki niso podani, se vzamejo iz tabele B.2.
- `nazivnaMoc` = P<sub>th,CHP100</sub> [kW]. Gorivo je `energent` OHT sistema
  (`zemeljskiPlin`, `UNP`, `ELKO`, `biomasa`, novi: `biometan`, `vodik`).
- Mesečno:
  - Q<sub>th,m</sub> = delež · Q<sub>gen,out,m</sub>, omejeno s P<sub>th,CHP100</sub> · t<sub>m</sub>;
  - gorivo E<sub>fuel,m</sub> = Q<sub>th,m</sub> / η<sub>th</sub>;
  - elektrika E<sub>el,m</sub> = Q<sub>th,m</sub> · η<sub>el</sub> / η<sub>th</sub> (linearna interpolacija po TSG 10.11 (2)).
- Preostanek toplote (`nepokritaEnergija`) prevzame drugi generator (kotel), kot že omogoča `delezPokrivanjaEnegije`.
- Izvoz: `proizvedenaElektricnaEnergija[12]`, `gorivo[12]`, `toplota[12]`.

### 2. faza – skupna obravnava proizvedene električne energije

- Logiko f<sub>match,m</sub> / porabljeno / oddano iz `FotonapetostniSistem` prenesti v skupni
  razred ali trait (npr. `ProizvodnjaElektricneEnergije`), ki ga uporabljata FV in SPTE.
- V `IzracunTSS` po OHT zbrati proizvodnjo SPTE po mesecih in jo ujemati s porabo stavbe
  skupaj s FV. Vrstni red pokrivanja porabe po tabeli 14 (prioriteta) oziroma sorazmerno.
- Baterija ali hranilnik → f<sub>match,m</sub> = 1 (TSG t. 9.3, enako kot pri FV).

### 3. faza – primarna energija, ROVE, izkaz

- Novi energenti v `TSSVrstaEnergenta` za izhode SPTE, s faktorji iz TSG 10.11 (3), (4) in tabele 1:
  - `toplotaSPTE`: f<sub>Pren</sub> 1, f<sub>Pnren</sub> 0, f<sub>Ptot</sub> 1;
  - `elektrikaSPTE` s faktorji glede na gorivo (fosilno, biomasa, obnovljivo plinasto).
- **Odločitev o bilanci** (treba potrditi):
  - (a) **po TSG 10.11**: vrednotijo se izhodi (toplota + elektrika); gorivo se ne šteje kot dovedeni energent;
  - (b) **po ISO 52000-1**: dovedeno gorivo s faktorji goriva, proizvedena elektrika kot »bonus«
    (zmanjša dovedeno elektriko, presežek oddan s k<sub>exp</sub>).

  PURES-3 in TSG napotujeta na (a); tabela 1 pa navaja posebne faktorje »SPTE v stavbi«. Preveriti na izvirni tabeli 1, katera
  vrednost f<sub>Ptot</sub> (1,4 / 1,5) se nanaša na kaj.
- ROVE:
  - 14. člen (1): toplota SPTE na neobnovljiva goriva šteje kot OVE;
  - 14. člen (2): SPTE v bližini šteje toploto (neobnovljiva goriva) ali toploto in elektriko (obnovljiva goriva).
- Izkaz:
  - v splošnih podatkih označiti »proizvodnja toplote in električne energije«;
  - E<sub>exp,el,an</sub>, Q<sub>exp,an</sub> (če SPTE oddaja toploto), f<sub>match,m</sub>, k<sub>exp</sub>;
  - prikaz η in proizvodnje na strani sistema OHT.

### 4. faza – SPTE v bližini in daljinski sistemi

- `lokacija`: `stavba` ali `blizina`, enako kot pri FV (`LokacijaSistema`).
- Za daljinsko ogrevanje s SPTE: energent `daljinsko` s certificiranimi faktorji dobavitelja
  (polje za vnos f<sub>Pren</sub>, f<sub>Pnren</sub>, f<sub>Ptot</sub> in delež SPTE/OVE).

### Shema, testi, dokumentacija

- `ogrevanjeSchema.json`: nova `oneOf` veja za `vrsta: "SPTE"` (`tip`, `nazivnaMoc`, izkoristki, `lokacija`).
- Testi:
  - generator (Q, gorivo, elektrika po mesecih za tip B.2);
  - ujemanje FV + SPTE;
  - bilanca po (a) z ročnim izračunom;
  - ROVE po 14. členu (1) in (2).
- Dokumentacija: `docs/SPTE-vnos-podatkov.md`.
- Referenčna stavba SPTE nima (tabele 11.x).

## Odprta vprašanja

1. Natančni faktorji tabele 1 za »SPTE v stavbi« in »SPTE na biomaso«: izvoz PDF je nečitljiv, preveriti je treba na izvirniku.
2. Izbira bilance (a) ali (b) za korak A/B, ali obe kot možnost.
3. Vrstni red ujemanja proizvedene elektrike FV in SPTE s porabo stavbe (tabela 14).
4. SPTE nad 50 kW<sub>e</sub>: TSG 10.11 obravnava le mCHP; za večje sisteme je potrebna metoda iz SIST EN 15316-4-5 ali nestacionarno modeliranje.
