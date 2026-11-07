# Podajanje oken in vrat (transparentni elementi ovoja)

Kako se v `cone.json` (`ovoj.transparentneKonstrukcije`) podajo dimenzije okna in
kaj iz tega izračuna PHPures. Koda: `TransparentenElementOvoja::parseConfig()`.

Povezan dokument: [TSG-1-004-skladnost.md](TSG-1-004-skladnost.md).

---

## Kaj izračun potrebuje

| Količina | Za kaj se uporabi |
|---|---|
| `povrsina` [m²] | celotna površina okna (steklo + okvir); transmisijske izgube, sončni dobitki |
| delež okvirja `delezOkvirja` [-] | sončni dobitki (zasteklena površina = `povrsina` · (1 − `delezOkvirja`)), U<sub>w</sub> okna iz U<sub>g</sub>, U<sub>f</sub>, Ψ |
| dolžina okvirja `dolzinaOkvirja` [m] | linijski toplotni most Ψ pri izračunu U<sub>w</sub> (če U<sub>w</sub> ni podan pri konstrukciji) |
| širina in višina stekla `sirinaStekla`, `visinaStekla` [m] | **samo za senčenje nadstreška in stranskih ovir** (`stranskoSencenje`, `sencenjeOvir`) |

## Trije načini podajanja

Okno se lahko podaja na enega od treh načinov. Vsi trije so enakovredni za
izračun transmisijskih izgub in sončnih dobitkov.

### 1. Delež okvirja (zasteklitve)

```json
{ "id": "O1", "idKonstrukcije": "O1", "povrsina": 2.4, "delezOkvirja": 0.3 }
```

Delež zasteklitve je 1 − `delezOkvirja`. Po želji se doda `dolzinaOkvirja`.
Ker dimenzij stekla ni, **senčenja nadstreška in stranic ni mogoče izračunati**
in je upoštevano kot da ga ni (faktor senčenja 1), tudi če je
`stranskoSencenje` vneseno. Senčenje okoliških ovir (`sencenjeOvir`) se prav
tako ne upošteva.

### 2. Širina in višina stekla

```json
{ "id": "O1", "idKonstrukcije": "O1", "povrsina": 2.4, "sirinaStekla": 1.0, "visinaStekla": 2.0 }
```

Če `delezOkvirja` ni podan, se izračuna kot
1 − `sirinaStekla` · `visinaStekla` / `povrsina`. Senčenje nadstreška in
stranic se izračuna.

### 3. Zunanja mera okna in širina okvirja

```json
{ "id": "O1", "idKonstrukcije": "O1", "povrsina": 2.4, "A": 1.2, "B": 2.0, "sirinaOkvirja": 0.08 }
```

`A` in `B` sta zunanji širina in višina okna [m]. Širina okvirja se vzame iz
elementa ali, če je ni, iz konstrukcije okna (`sirinaOkvirja` v
`oknavrata.json`). Iz tega sledita `sirinaStekla` = `A` − 2 · `sirinaOkvirja`,
`visinaStekla` = `B` − 2 · `sirinaOkvirja` in `dolzinaOkvirja` = 2 · `A` + 2 · `B`.
Delež okvirja se izračuna kot pri načinu 2. Senčenje se izračuna.

Shema `schemas/Pures/coneSchema.json` zahteva, da je pri vsakem oknu podan vsaj en od
teh treh načinov (`delezOkvirja`; ali `sirinaStekla` in `visinaStekla`; ali `A` in `B`).
Okno samo s površino ali samo z eno mero stekla shema zavrne. Shema ne more
preveriti, da je pri načinu 3 širina okvirja podana pri elementu ali konstrukciji.

Vsa številska polja lahko vsebujejo izraz (npr. `"0.5 * 2.85 * 1.083"`);
v izrazu je na voljo spremenljivka `povrsina`.

## Kaj se podaja kje

**Konstrukcija okna** (`oknavrata.json`), eden od dveh načinov:

| Način | Obvezna polja | Opomba |
|---|---|---|
| a) iz sestavnih delov | `Ug`, `Uf`, `g`, `Psi` | U<sub>w</sub> = (A<sub>g</sub> · U<sub>g</sub> + A<sub>f</sub> · U<sub>f</sub> + l · Ψ) / A; potrebuje delež okvirja elementa |
| b) celotni U<sub>w</sub> | `Uw` | delež okvirja vpliva samo na sončne dobitke; `g` je privzeto 0,5 |

Vrata (`vrsta` 2 in 3) imajo samo `Ud`. Neobvezno: `sirinaOkvirja` (za način 3
spodaj), `faktorSencil`, `stranskoSencenje` (privzeto za vse elemente te
konstrukcije).

**Element ovoja** (`cone.json`): `idKonstrukcije`, `povrsina` in en od načinov
1 do 3 zgoraj. Naklon in orientacija se lahko podata pri elementu ali se
prevzameta iz stene, v katero je okno vgrajeno (`idElementaVgradnje`);
vodoraven element (naklon 0) orientacije ne potrebuje.

## Povzetek veljavnih kombinacij

| # | Podano pri elementu | Delež okvirja | Dolžina okvirja | Senčenje nadstreška/stranic |
|---|---|---|---|---|
| 1 | `delezOkvirja` | podan | `dolzinaOkvirja` ali 1 m | ni (faktor 1) |
| 2 | `sirinaStekla` + `visinaStekla` | 1 − š·v / površina | `dolzinaOkvirja` ali 1 m | da |
| 2b | `sirinaStekla` + `visinaStekla` + `delezOkvirja` | podan (ima prednost) | `dolzinaOkvirja` ali 1 m | da |
| 3 | `A` + `B` (+ `sirinaOkvirja`) | 1 − š·v / površina | 2A + 2B | da |
| 3b | `A` + `B` + `delezOkvirja` | podan (ima prednost) | 2A + 2B | da |

Kombinacije, ki ne dajo uporabnega rezultata: samo `povrsina` (delež okvirja 1,
brez sončnih dobitkov); samo ena od mer stekla; `A` in `B` brez širine okvirja
(ne pri elementu ne pri konstrukciji), ker se takrat mere stekla ne izračunajo.

## Prednost in privzete vrednosti

- Če je `delezOkvirja` podan, se uporabi **vedno**, tudi če sta podani širina in
  višina stekla (takrat služita samo senčenju).
- Če ni podan niti `delezOkvirja` niti obe dimenziji stekla, je `delezOkvirja` = 1:
  okno nima zasteklitve in nima sončnih dobitkov. Pri vratih je to običajno
  prav, pri oknu je to verjetno napaka vnosa.
- `dolzinaOkvirja` je privzeto 1 m. Vpliva samo, če konstrukcija nima podanega
  U<sub>w</sub> (Ψ · l / A).
- Vrata (`vrsta` 2 in 3) imajo U<sub>d</sub> iz konstrukcije; za sončne dobitke
  velja enako kot za okna, zato jim podaj `delezOkvirja` (običajno 1).

## Senčenje: kaj mora biti podano

| Vnos | Potrebuje `sirinaStekla` in `visinaStekla` |
|---|---|
| `stranskoSencenje` (nadstrešek, leva in desna stranica) | da |
| `sencenjeOvir` (okoliške ovire, horizont) | da |
| `faktorSencil` (senčila, vpliva na hlajenje) | ne |

Če sta širina in višina stekla 0 ali ju ni, je faktor senčenja nadstreška in
stranic 1 (senčenja ni). Do vključno različice pred popravkom z dne
6. 11. 2026 je koda v tem primeru namesto 1 uporabila 0, zato je bilo okno v celotnem
deležu sončnega obsevanja štet kot popolnoma zasenčeno in so bili sončni
dobitki oken z vnesenim senčenjem, a brez dimenzij stekla, prenizki.
Elaborati, računani pred tem datumom, jih je treba preračunati.

## Priporočilo

- Če je senčenje pomembno (nadstreški, balkoni, globoke špalete), podaj način 2
  ali 3.
- Če so znani samo deleži (podatek proizvajalca), podaj način 1; senčenje
  nadstreška v tem primeru ni modelirano.
