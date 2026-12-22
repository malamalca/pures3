# Dnevnik sprememb

## 2026

### December
- Razvod TSV v ogrevanem delu stavbe za mesece brez potrebe po ogrevanju uporablja 22 °C.
  V mesecih z ogrevanjem ostane v veljavi projektna temperatura cone. Sprememba vpliva na
  izgube razvoda in toploto, ki se vrača v cono, tudi pri ločenem sistemu TSV.
- Pri hlajenju se v izračunu TSS upošteva vračljiva toplota TSV in ogrevanja v isti coni.
  V kombiniranih sistemih se ure delovanja regulatorjev in črpalke hlajenja računajo iz hladilne
  obremenitve in moči generatorja hladu. To lahko spremeni porabo elektrike obstoječih projektov.
- Vodno hlajeni kompresorji podpirajo vnos specifičnih električnih moči prenosnika za odvod toplote
  in črpalke hladilne vode. Poročilo opozori na ekstrapolacijo faktorja `f_hr,pl`.
  [Vhodni podatki](schemas/Pures/ogrevanjeSchema.json) in
  [primerjava s PURES 3](tests/Pures/TSS/Generatorji/HladilniKompresorTest.php).
- Različica v2.0 zahteva PHP 8.2 ali novejši PHP 8.x. Composer ob namestitvi in posodobitvi
  pripravi pisave za TCPDF 7. Izvoz PDF preverja nov test z glavo, nogo in slovenskimi znaki.
- PHPStan 2.4 in preverjanje kode na ravni 7 tudi v GitHub Actions.
- Vračljive izgube razvoda TSV se prenesejo v ogrevanje tudi med ločenimi sistemi iste cone
  (sistem samo za TSV + sistem ogrevanja); prej so se upoštevale le znotraj istega sistema OHT.
  Popravljen tudi prenos izgub pri referenčni stavbi (vpisane so bile na vhodne podatke namesto na sistem)
- Nov končni prenosnik hlajenja `ploskovnoHlajenje` (podno, stensko, stropno) po orodju PURES 3
  (Δθstr, Δθemb, Δθim = -0,3 K, Δθe,sol = 12 K). Pri hladilnih prenosnikih je regulacija `sobniTermostat`
  zdaj pravilno -1,6 K (prej je ta vrednost pripadla `termostatNaPeci`)
- Razvlaževanje pri hlajenju s hladno vodo usklajeno z orodjem PURES 3 (list C, I101): izgube končnih
  prenosnikov se računajo od QC,nd + QDHU,nd, razvod, ure delovanja in generator pa QDHU,nd upoštevajo
  samo pri ventilatorskih konvektorjih (pri ploskovnem hlajenju ne). Prej generator QDHU,nd ni pokrival,
  ure delovanja pa so ga upoštevale vedno
- Ure delovanja generatorja hladu (sistem s hladno vodo) vključujejo izgube končnih prenosnikov in razvoda
  kot v orodju (makro prepiše I26:T27 iz I108:T109); vplivajo na f_C,pl in na pomožno energijo
- Hlajenje: izgube končnega prenosnika niso nikoli negativne (I124); prej je razvlaževanje v mesecu
  brez potrebe po hlajenju zmanjšalo obremenitev generatorja pod nič
- Ure delovanja hladilnih generatorjev (kompresor, split) so omejene na 24 ur na dan (I109), enako za
  f_C,pl in pomožno energijo kompresorja, črpalke in prenosnikov
- Izračun lastne rabe fotonapetostnih sistemov ne šteje več odvedene toplote hlajenja kot električne
  porabe (obravnavana in referenčna stavba)
- Pri več fotonapetostnih sistemih vsak naslednji pokriva le porabo, ki je prejšnji niso pokrili; prej je
  vsak dobil celotno porabo stavbe, skupna v stavbi porabljena energija pa je lahko presegla porabo
- Nezahtevna stavba: kazalniki energetske izkaznice se ne prikažejo z razredom A1, stran EI se ne doda v elaborat
- Ponovna analiza sistema OHT ne prišteje lastnih vračljivih izgub TSV prejšnjega izračuna
- Shema ogrevanja: dovoljene vrste regulacije temperature so omejene po vrsti končnega prenosnika;
  pri peči na drva in električnem ogrevalu je regulacija obvezna
- `bin/pures.php` vrne izhodno kodo ukaza (1 ob zavrnjenem vhodu)

### Oktober–november
- Ukaz `PretvorbaKoordinat`: pretvorba koordinat D96/TM ⇄ D48/GK po modelu GURS 4.0,
  z geografskimi koordinatami (ETRS89) in povezavo na Google Maps
- Ploskovna ogrevala: odstranjena napačna oblika sistema `stopno` (pravilno `stropno`)
- Priloge (pdf) iz splošnih podatkov se pripnejo na konec elaborata
- Popravki za optimizacije in hrup, drobni popravki

### September
- Izračun odmevnega hrupa
- Sheme in validacija vhodov za hrup (zračni, udarni, strojni, mali elementi)
- Nov PDF pogon, kazalniki, kompenzacije Y
- Transparentne konstrukcije v izkazu
- Popravek fRsi za vkopane konstrukcije

### Julij–avgust
- Pomožni elementi pri ločilnih konstrukcijah
- Odstranjeno podvajanje podatkov v `cone.json` in `stavba.json`
- Sheme, popravek za horizontalna okna/kupole, popravki CI

### Junij
- Skladnost s TSG (pregled, klasifikacije, referenčne cone, temperatura tople vode)
- Validacijski testi, popravki TSS

### Marec–maj
- Obračun zemljine pri konstrukcijah
- Faktor senčil pri konstrukcijah
- Popravki solarnega panela in zalogovnika

### Januar
- Prikaz referenčnih konstrukcij
