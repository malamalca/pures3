# Odprti TODO-ji

Seznam odprtih opravil in odločitev. Stanje: 7. 11. 2026.
Zahtevnost: **majhna** (vhodni podatek, shema, test), **srednja** (nova metoda ali preoblikovanje),
**velika** (spremeni rezultate, potrebna primerjava z Excelom oziroma podatki iz standarda).
Podrobnosti za velike točke: [TODO-velika-zahtevnost.md](TODO-velika-zahtevnost.md).

Viri: standardi v `D:\SynologyDrive\Standardi`, TSG-1-004:2022 v `D:\SynologyDrive\_TSG-1-004_2022_unlocked.pdf`, Excel `PURES 3` (V200).
Ni na voljo: EN 15316-4-5, SIST EN 15316-3 (razvod TSV), EN 16798-13 (hlajenje — iz nje so tabele
koeficientov `f_hr,pl` in `f_C,pl,k`, ki jih TSG ne povzema; povzete so iz orodja PURES 3).

## Za implementacijo

### Srednja zahtevnost

- [ ] `Hranilniki/PosrednoOgrevanHranilnik.php` (`f_povezava`): izgube cevne povezave hranilnik–grelnik, kadar nista v istem prostoru (poglavje 8.2.1.1). EN 15316-3-3:2007 (poglavje 6) metodo prepušča nacionalnemu dodatku, poglavje 7.3 napotuje na EN 15316-3-2; TSG je ne vsebuje. Brez vira ni mogoče implementirati.

### Velika zahtevnost (spremeni rezultate)

- [ ] `Razvodi/RazvodTSV.php`: ure kroženja TSV (`$steviloUrCrpalke = 2`, enačba (142)). Brez črpalke je 2 h kot v Excelu; s črpalko brez vnesenega časa PHP uporabi enačbo (142), Excel 24 h, TSG za referenčno stavbo 4 h oziroma brez recirkulacije. DIN EN 15316-3-2, dodatek F: poenostavljeno 24 h (t_pmp); enačba F.6 velja le za stanovanjske bloke, za nestanovanjske stavbe dnevni čas uporabe. Odločiti privzeto vrednost (24 h kot Excel ali F.6).
- [ ] Referenčna stavba: `n50` in lega. TSG, tabela 8.10.3 (za `QH,nd`, `QC,nd`): `n50 = 2,0 h⁻¹, neizpostavljena lega`; točka 11: 1,5 h⁻¹, pri rekonstrukciji 2,0 h⁻¹. PHP in Excel: 1,5 (2,0 pri rekonstrukciji), lega kot v projektu. Odločiti, kaj velja, in kaj je "neizpostavljena lega" (razred 3 zavetrovanosti: `povprecnaStavbaVMestu`, `stavbaVGozdu`; vpliv na `Q_H,nd,ref` od −2,8 % do +17,8 %).

## Odločitve in razlike do Excela

- [ ] **Hladilni kompresor: pomožna energija prenosnika za odvod toplote.** Orodje PURES 3 pri vodno hlajenem sistemu računa še `W_hr,el,in = Q_hr,out·p_hr,el·f_hr,PL,el` (vrstica 44) in `W_dis,hr,el,in = Q_hr,out·p_dis,hr,el` (vrstica 45); `f_hr,PL,el` je 1 / 0,1 / 0,45 oziroma 0,8 glede na `E13` in način odvoda toplote (stolpca AB in AC, vrstice 177–182, že implementirano v `VrstaRegulacijeTemperatureHladilneVode::faktorDelneObremenitve()`). PHP teh dveh členov ne upošteva. V praznem orodju sta `E44` in `E45` nevnesena, zato je tudi tam rezultat 0; dodati vhodna podatka `p_hr,el` in `p_dis,hr,el` in oba člena v `potrebnaElektricnaEnergija()`.
- [ ] **Hladilni kompresor: spodnja meja območja veljavnosti `f_hr,pl`.** Orodje ima v stolpcih AI in AJ meje polinoma (zračno 12–35 °C, vodni stolp 20–40 °C, suhi prenosnik 20–50 °C), a jih nobena formula ne uporablja. Zgornja meja je zdaj preverjena pri vodnem hlajenju (`izracunTvstopneHladilneVode()` javi napako, ker nad njo `f_hr,pl` postane negativen in da negativno potrebno energijo; pri suhem prenosniku je ničla pri 85,1 °C za batni in turbinski ter 65,5 °C za spiralni in vijačni, pri stolpu pri 65,7 °C). Spodnja meja ni preverjena, ker tam polinom ostane pozitiven in gre le za ekstrapolacijo — testni projekt z vodnim stolpom da 19,0 °C, torej malo pod mejo 20 °C. Odločiti, ali naj se temperatura omeji, naj se izpiše opozorilo ali naj ostane tako. Pri zračnem hlajenju meji 12–35 °C nista preverjeni; tam sta oba polinoma brez realnih ničel (negativna diskriminanta), zato je `f_hr,pl` vedno pozitiven.
- [ ] **Hladilni kompresor: negativen `f_EER,corr` pri zračnem hlajenju v mrzlem mesecu.** Imenovalec `(ϑ_amb + Δϑcond) − (ϑ_out − Δϑevap)` postane negativen, kadar je temperatura okolja kondenzatorja nizka (pri privzetih 20 °C ohlajene vode, `Δϑcond` 10 K in `Δϑevap` 6 K že pod 4 °C), kar da negativno potrebno energijo. Dosegljivo le, če ima cona hladilno obremenitev v mrzlem mesecu in kondenzator ni v kanalu. Obstoječa varovalka v kodi pokrije samo točno ničlo. Preveriti, kako to obravnava Excel, in se odločiti. Stanje pred spremembo vodnega hlajenja je nespremenjeno.
- [ ] **Preizkus izvoza vodno hlajenega sistema v orodju.** Izvoz je preverjen le s ponarejenim objektom Excela (vrstni red in vrednosti celic) in s primerjavo nizov proti spustnim seznamom. Dejanska primerjava Excel : PHPures za vodno hlajen sistem še ni bila narejena — za to je potreben projekt z vodno hlajenim sistemom in odklenjen VBA v orodju. Preveriti tudi, ali makro orodja iteracijo temperature hladilne vode požene tudi ob spremembi `E29` (izvoz zato `E29` vnese pred `E12`/`E13`), in ali se izračunana `ϑC,wat,hr,in` v orodju ujema s PHPures.
- [ ] **Izgube v stanju pripravljenosti kotla (enačba 133).** Excel jih v enačbi 131 ne upošteva, PHP sledi Excelu. Odločiti, ali ostane (standard predvideva prištevanje).
- [ ] **Vračljive izgube črpalke TSV (enačba 149).** Excel jih ne upošteva, PHP jih. Odločiti, ali se uskladi z Excelom.
- [ ] **Imena primerov v `VrstaIzpostavljenostiFasad`.** `VecFasad` ima vrednost `izpostavljenaEnaFasada`, `EnaFasada` pa `izpostavljenihVecFasad` (zamenjana imena). Izračun je pravilen, a ime zavaja.

## Skill `phpures-v-excel`: znane omejitve

- Orodje mora imeti odklenjen projekt VBA (sicer makro analize javi napako 13).
- Orodje pozna eno oviro na kvadrant (senčenje ovir); pri več ovirah skill vzame tisto z največjim kotom.
- Makro lista `H` ob spremembi `I56`/`L59`/`O56` po pomoti zapiše relativno moč namesto COP; skill COP in moč za TČ voda/voda in zemlja/voda zapiše sam po vnosu vseh vhodov.
