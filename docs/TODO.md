# Odprti TODO-ji

Seznam odprtih opravil in odločitev. Stanje na dan 21. 12. 2026.
Zahtevnost: **majhna** (vhodni podatek, shema, test), **srednja** (nova metoda ali preoblikovanje),
**velika** (spremeni rezultate, potrebna primerjava z Excelom oziroma podatki iz standarda).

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

- [ ] **Izgube v stanju pripravljenosti kotla (enačba 133).** Excel jih v enačbi 131 ne upošteva, PHP sledi Excelu. Odločiti, ali ostane (standard predvideva prištevanje).
- [ ] **Vračljive izgube črpalke TSV (enačba 149).** Excel jih ne upošteva, PHP jih. Odločiti, ali se uskladi z Excelom.

## Skill `phpures-v-excel`: znane omejitve

- V200 za cevi TSV v ogrevani coni uporablja 20 °C vse leto, lokacijo črpalke pa veže na lokacijo hranilnika.
- Orodje mora imeti odklenjen projekt VBA (sicer makro analize javi napako 13).
- Orodje pozna eno oviro na kvadrant (senčenje ovir); pri več ovirah skill vzame tisto z največjim kotom.
- Makro lista `H` ob spremembi `I56`/`L59`/`O56` po pomoti zapiše relativno moč namesto COP; skill COP in moč za TČ voda/voda in zemlja/voda zapiše sam po vnosu vseh vhodov.
