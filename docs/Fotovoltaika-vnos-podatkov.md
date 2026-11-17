# Podajanje fotonapetostnih sistemov (fotovoltaika)

Kako se v `podatki/TSS/fotovoltaika.json` podajo fotonapetostni (PV) sistemi,
kje so lahko (na stavbi, na isti transformatorski postaji, oddaljeni), kako se
upošteva lastništvo in kaj iz tega izračuna PHPures.

Koda: `FotonapetostniSistem` (`src/Calc/GF/TSS/FotonapetostniSistemi/`),
`LokacijaSistema` (izbire), `ManjzahtevnaStavba::analizaTSS()`.
Shema: `schemas/Pures/fotovoltaikaSchema.json`.

Viri: Pravilnik o učinkoviti rabi energije v stavbah (PURES-3, Ur. l. RS,
št. 70/22, 161/22, 129/23, 103/24, 94/25) – 2. člen (10. točka), 12. člen
(6. odstavek), 14. člen, Priloga 1 (tabela 13); TSG-1-004:2022, točke 9.2, 9.3
in 9.4.

Povezan dokument: [ROVE-kompenzacijski-faktor.md](ROVE-kompenzacijski-faktor.md).

---

## Osnovni podatki

```json
[
    {
        "id": "PV1",
        "idCone": "Cona1",
        "vrsta": "monokristalne",
        "nazivnaMoc": 5,
        "orientacija": "J",
        "naklon": 30,
        "vgradnja": "dobroPrezracevani"
    }
]
```

| Polje | Pomen |
|---|---|
| `nazivnaMoc` [kW] **ali** `povrsina` [m²] | velikost sistema; iz enega se izračuna drugo s K<sub>pk</sub> |
| `vrsta` | vrsta sončnih celic (določa K<sub>pk</sub>, če `koeficientMoci` ni podan) |
| `orientacija`, `naklon` | obsevanje po ARSO; pri naklonu 0° mora biti orientacija prazna (`""`) |
| `vgradnja` | `neprezracavani`, `zmernoPrezracevani`, `dobroPrezracevani` (f<sub>perf</sub>) |
| `kontrolniFaktor` | faktor, s katerim se pomnoži oddana energija (privzeto 1) |

## Povezava z omrežjem, baterija, hranilnik toplote → f<sub>match,m</sub>

TSG-1-004:2022, t. 9.3 (1) in tabela 9.4: faktor ujemanja f<sub>match,m</sub> = 1
le, kadar se proizvedena električna energija shranjuje v baterijah
(≥ 0,1 kWh/m² A<sub>use</sub>) ali porablja za toploto s hranilnikom
(≥ 75 % dnevne rabe). Sama priključitev na omrežje **ne** zadošča.

| `oddajaVOmrezje` | `vgrajenHranilnik` / `ogrevanjeTSV` | f<sub>match,m</sub> | Presežek |
|---|---|---|---|
| `true` (privzeto) | `false` | po formuli TSG (< 1) | oddan v omrežje |
| `true` | `true` | 1 | oddan v omrežje |
| `false` | `false` | po formuli TSG (< 1) | izgubljen |
| `false` | `true` | 1 | ni oddaje |

Formula (TSG t. 9.3): f = (x + 1/x − 1) / (x + 1/x), x = E<sub>pr,on-site,m</sub> / E<sub>use,m</sub>.
V stavbi porabljena energija: E<sub>pr-use,m</sub> = f<sub>match,m</sub> · MIN(E<sub>pr,m</sub>; E<sub>use,m</sub>).

## Kontrolni faktor oddane energije k<sub>exp</sub>

PURES-3, Priloga 1, tabela 13 (leto se vzame iz datuma projekta v
`splosniPodatki.json`, kot pri X<sub>OVE</sub> in X<sub>p</sub>):

| Oddan energent | k<sub>exp</sub> |
|---|---|
| toplota za ogrevanje ali hlajenje | 1,0 |
| električna energija do 1. 1. 2026 | 1,0 |
| električna energija od 1. 1. 2026 | 0,8 |
| električna energija iz sistema z baterijami (`vgrajenHranilnik`) | 1,0 |

## Lokacija sistema (`lokacija`)

| Vrednost | Pomen | Pravna podlaga | Upošteva se v |
|---|---|---|---|
| `stavba` (privzeto) | v, na ali ob stavbi | 14. člen (1) | E<sub>Ptot,an</sub> (Ep) in ROVE |
| `istaTP` | v neposredni bližini – priključen v javno omrežje **iste transformatorske postaje** kot stavba | 14. člen (2), 4. alineja; 2. člen, 10. točka; TSG t. 9.3 | E<sub>Ptot,an</sub> (Ep) in ROVE |
| `oddaljen` | oddaljeni sistem za pridobivanje energentov OVE, z lastniškim ali solastniškim deležem | 14. člen (3) | **samo ROVE** |

```json
{
    "id": "OVE_TP",
    "idCone": "Cona1",
    "lokacija": "istaTP",
    "opisLokacije": "SE na strehi sosednjega objekta, priključena na TP Poljubinj (soglasje SODO št. ...)",
    "vrsta": "monokristalne",
    "nazivnaMoc": 3,
    "orientacija": "J",
    "naklon": 30,
    "vgradnja": "dobroPrezracevani",
    "oddajaVOmrezje": true
}
```

- Pri `istaTP` se v izračunu sistem obravnava enako kot sistem na stavbi
  (TSG t. 9.3 obravnava proizvodnjo »v, na, ob stavbi ali njeni neposredni
  bližini« enako). Na strani fotonapetostnega sistema se izpiše status in
  pravna podlaga.
- Pri `oddaljen` se po 14. členu (3) z oddaljenim sistemom dokazuje le
  ROVE<sub>min</sub>. Sistem zato **ne** zmanjša E<sub>Ptot,an</sub>, ne nastopa
  v poljih izkaza E<sub>exp,el,an</sub> in f<sub>match,m</sub>. Prispeva le k
  E<sub>Pren</sub> in E<sub>Ptot</sub> pri izračunu ROVE (izvoz
  `obnovljivaPrimarnaEnergijaOddaljeni`, `skupnaPrimarnaEnergijaOddaljeni`).
  `lastnistvo` je obvezno.
- Vrstni red po 14. členu: (2) in (3) se uporabita, kadar ROVE ni mogoče
  zagotoviti s sistemi v, na ali ob stavbi; to se utemelji v tehničnem poročilu.

`opisLokacije` je prosto besedilo za dokazila (lokacija elektrarne,
transformatorska postaja, soglasje distributerja, pogodba o pripisu
proizvodnje). Izpiše se na strani fotonapetostnega sistema.

## Lastništvo (`lastnistvo`)

```json
{
    "id": "SE_oddaljena",
    "idCone": "Cona1",
    "lokacija": "oddaljen",
    "lastnistvo": {"vrsta": "solastnik", "delez": 0.25, "opis": "Pogodba o solastništvu SE Tolmin, 25 %"},
    "vrsta": "monokristalne",
    "nazivnaMoc": 20,
    "orientacija": "J",
    "naklon": 30,
    "vgradnja": "dobroPrezracevani"
}
```

| Polje | Pomen |
|---|---|
| `lastnistvo.vrsta` | `lastnik` (privzeto) ali `solastnik` |
| `lastnistvo.delez` | lastniški delež investitorja stavbe, 0 < delež ≤ 1 (privzeto 1) |
| `lastnistvo.opis` | dokazila o lastništvu |

- `nazivnaMoc`/`povrsina` se podata za **celotno** elektrarno; stavbi se
  pripiše le `delez` proizvodnje (E<sub>PV,pr,m</sub> se pomnoži z deležem).
- Lastništvo je obvezno pri `lokacija: "oddaljen"`; pri `istaTP` in `stavba`
  je neobvezno (npr. solastništvo elektrarne na isti TP).
- Na strani fotonapetostnega sistema se izpišejo vrsta lastništva, delež in
  dokazila.

## Primarna energija in ROVE (TSG t. 9.2)

- **Korak A**: vsa dovedena in vsa v, na, ob stavbi ali v bližini proizvedena
  energija, brez odbitka oddaje → ROVE = E<sub>Pren,an</sub> / E<sub>Ptot,an</sub>
  (izvoz `skupnaPrimarnaEnergijaKorakA`). Pri `oddaljen` se doda prispevek
  oddaljenih sistemov.
- **Korak B**: od E<sub>Ptot,an</sub> se odšteje k<sub>exp</sub> · E<sub>exp</sub> · f<sub>Ptot</sub>
  → kazalnik Ep (`skupnaPrimarnaEnergija`, `specificnaPrimarnaEnergija`).

## Polja izkaza (podrocjeSNES)

| Polje | Vir |
|---|---|
| Q<sub>exp,an</sub> | `skupnaOddanaToplota` (PV ne oddaja toplote → 0) |
| E<sub>exp,el,an</sub> | `skupnaOddanaElektricnaEnergija` (brez oddaljenih sistemov) |
| f<sub>match,m</sub> | `faktorUjemanja` – povprečje mesečnih vrednosti sistemov (brez oddaljenih) |
| k<sub>exp</sub> | `k_exp` – tehtano po oddani električni energiji; brez oddaje vrednost po datumu projekta |
