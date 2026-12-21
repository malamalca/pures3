# Pretvorba koordinat D96/TM ⇄ D48/GK ⇄ lat/lon

Projektni podatki PHPures (`stavba.koordinate`) so v državnem koordinatnem
sistemu **D48/GK** (`Y` = vzhod, `X` = sever), saj so v tem sistemu podane tudi
klimatske podlage (`config/YXTemp.json`, `config/YXVlaga.json`). Geodetski
podatki in javni portali pa koordinate praviloma podajajo v **D96/TM**
(`e` = vzhod, `n` = sever). Ukaz `PretvorbaKoordinat` pretvori med obema
sistemoma.

## Uporaba

```bash
bin/pures PretvorbaKoordinat <vzhod> <sever> [--obratno] [--json]
```

- privzeto: D96/TM (`e`, `n`) → D48/GK (`y`, `x`)
- `--obratno` (ali `--d48-v-d96`): D48/GK (`y`, `x`) → D96/TM (`e`, `n`)
- `--json`: izpis v obliki JSON
- `--pomoc`: navodila

V obeh smereh izpiše tudi geografske koordinate in povezavo na Google Maps.

Primer:

```bash
bin/pures PretvorbaKoordinat 462000 101000
```

```text
Model: GURS, vsedržavna trikotniška transformacija 4.0
D96/TM  e = 462000.000, n = 101000.000
D48/GK  y = 462370.973, x = 100513.544
ETRS89  lat = 46.04774540, lon = 14.50897333
        46° 2' 51.88" N, 14° 30' 32.30" E
Trikotnik modela: 264-290-291
Google Maps: https://www.google.com/maps/search/?api=1&query=46.047745,14.508973
```

Ukaz samo izpiše rezultat; projektnih datotek ne bere in ne spreminja.
Pretvorjene koordinate je treba v `splosniPodatki.json` vpisati ročno.

## Uporaba v kodi

```php
use App\Lib\Koordinate;

$koordinate = new Koordinate();

$d48 = $koordinate->d96ToD48(462000, 101000);   // ['y' => ..., 'x' => ..., 'trikotnik' => ...]
$d96 = $koordinate->d48ToD96(462370.973, 100513.544); // ['e' => ..., 'n' => ..., 'trikotnik' => ...]

$geo = $koordinate->d96ToLatLon(462000, 101000);          // ['lat' => ..., 'lon' => ...]
$geo = $koordinate->d48ToLatLon(462370.973, 100513.544);  // ['lat' => ..., 'lon' => ..., 'trikotnik' => ...]

$povezava = Koordinate::googleMaps($geo['lat'], $geo['lon']);
$zapis = Koordinate::stopinjeMinuteSekunde($geo['lat'], 'NS'); // 46° 2' 51.88" N
```

Razred `App\Lib\Koordinate` naloži datoteke modela šele ob prvi pretvorbi v
posamezni smeri, zato je v enem procesu smiselno uporabiti isti objekt za več
točk.

## Model

Uporabljen je uradni model GURS **vsedržavna trikotniška transformacija,
različica 4.0 (29. 5. 2017)**. Sestavljata ga:

- 899 virtualnih veznih točk (VVT) z znanimi pari koordinat v obeh sistemih,
- 1776 trikotnikov Delaunayjeve triangulacije, za vsakega so podani parametri
  afine transformacije:

  ```text
  y = A + B · e + C · n
  x = D + E · e + F · n
  ```

Datoteke modela so v mapi `config/koordinate` in so bitno enake uradnim
datotekam GURS (`TM2GK_VVT4.csv`, `TM2GK_PRM4.csv`, `GK2TM_VVT4.csv`,
`GK2TM_PRM4.csv`). V vseh štirih datotekah so stolpci:

- VVT: `oznaka, ciljni vzhod, ciljni sever, izvorni vzhod, izvorni sever`
- PRM: `oznaka1, oznaka2, oznaka3, A, B, C, D, E, F`

## Geografske koordinate

D96/TM je transverzalna Mercatorjeva projekcija elipsoida GRS80 (EPSG:3794):

| parameter | vrednost |
| --- | --- |
| srednji meridian | 15° |
| modul projekcije | 0,9999 |
| pomik vzhodne koordinate | 500.000 m |
| pomik severne koordinate | −5.000.000 m |

Geografske koordinate se izračunajo z inverzno projekcijo po Snyderjevih
vrstah (USGS Professional Paper 1395), ki so na območju Slovenije natančne
bolje od milimetra. Rezultat je v **ETRS89**; razlika do trenutne realizacije
WGS84 je pod pol metra, kar za prikaz na zemljevidu ni pomembno.

Koordinate D48/GK se najprej po modelu GURS pretvorijo v D96/TM in šele nato v
geografske koordinate. Neposredna inverzna projekcija D48/GK bi vrnila
geografske koordinate starega datuma (Bessel 1841), ki so od WGS84 oddaljene
več sto metrov — torej na zemljevidu vidno napačna lokacija.

## Omejitve

- Model se **ne ekstrapolira**: točka izven triangulacije vrne
  `OutOfBoundsException`.
- Območje modela je precej večje od ozemlja Slovenije (vsebuje tudi obrobne
  trikotnike), zato tudi koordinata daleč od Slovenije lahko vrne rezultat.
  Smiselnost vhodnih koordinat preveri uporabnik; shema `splosniPodatki`
  omejuje `Y` na 375.500–624.500 in `X` na 30.500–193.500.
- Na skupnem robu dveh trikotnikov se uporabi prvi ustrezni trikotnik. Ker so
  parametri sosednjih trikotnikov zvezni na robu, je razlika zanemarljiva
  (preverjeno: pod 1 µm).
- Točka, ki sovpada z virtualno vezno točko, dobi njene uradne pripadajoče
  koordinate; oznaka trikotnika je v tem primeru `VVT:<oznaka>`.
- Transformacija je ravninska (2D); višine ne obravnava.
- Model je različica 4.0 iz leta 2017. Pred uradno rabo preverite, ali GURS
  objavlja novejšo različico.

## Preverjanje

Enotski testi so v `tests/Pures/KoordinateTest.php`. Poleg kontrolne točke iz
uradne datoteke preverjajo vseh 899 veznih točk, točko znotraj trikotnika,
obe smeri pretvorbe in zavrnitev točke izven modela.

Inverzna projekcija je bila preverjena z dvema neodvisnima referencama:
z meridianskim lokom po numerični integraciji (Gauss-Legendre) in z direktno
projekcijo po Krügerjevih vrstah na mreži 560 točk nad Slovenijo. Največje
odstopanje je bilo 0,11 mm.
