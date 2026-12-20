# Modul Bookurier Courier pentru PrestaShop

- integrare Bookurier (livrare standard),
- integrare Sameday (livrare la adresa) si Sameday Locker,
- integrare DPD, FAN Courier, GLS si Dragon Star Curier (livrare la adresa),
- generare AWB automata sau manuala din Back Office,
- reguli dupa judetul si localitatea de livrare, cu ordine de rezerva configurabila.

Compatibilitate: PrestaShop `1.7+`, `8.x`, `9.x`.

## Functionalitate

- Creeaza 2 carriers la instalare: `Livrare prin curier` si `Sameday Locker`.
- Genereaza AWB automat pe statusurile selectate.
- Permite generare manuala AWB din comanda (daca `Auto generate AWB` este OFF).
- Pentru `Sameday Locker`, clientul selecteaza lockerul in checkout.
- Afiseaza in Back Office un panel cu: numarul de AWB, status si link de download PDF.

## 1. Instalare

1. Copiaza folderul modulului in `modules/bookurier`.
2. In Back Office mergi la `Modules > Module Manager`.
3. Cauta `Bookurier Courier` si apasa `Install`.

Pentru actualizare, foloseste `Upgrade` din Module Manager, fara dezinstalare.

## 2. Configurare rapida

Mergi la `Modules > Module Manager > Bookurier Courier > Configure`.

Completeaza:

- `Bookurier API Username`
- `Bookurier API Password`
- `Bookurier API Key (Tracking)`
- `Bookurier Default Pickup Point`
- `Bookurier Default Service`

Setari AWB:

- `Auto generate AWB` = ON/OFF
- `Auto AWB allowed statuses` = statusurile care declanseaza AWB automat

Setari SameDay Locker (optional):

- `Enable SameDay` = Yes
- `SameDay Environment` = Production (implicit) / Demo
- `SameDay API Username`
- `SameDay API Password`
- `Save` (pentru incarcare lista pickup points)
- selecteaza `SameDay Pickup Point`
- selecteaza `SameDay Package Type`
- pentru livrarea la locker, apasa `Sync SameDay Lockers`

Setari DPD (optional):

- `Enable DPD` = Yes
- `DPD API Username`
- `DPD API Password`

Setari FAN Courier (optional):

- `Enable FAN Courier` = Yes
- `FAN Courier API Username`
- `FAN Courier API Password`
- `FAN Courier Client ID`
- `FAN Courier Parcel Length (cm)`
- `FAN Courier Parcel Width (cm)`
- `FAN Courier Parcel Height (cm)`

Setari GLS (optional):

- `Enable GLS` = Yes
- `GLS Environment` = Production / Demo
- `GLS API Username`
- `GLS API Password`
- `GLS Client Number`
- completeaza campurile `GLS Pickup` cu numele, adresa, localitatea, codul postal si telefonul expeditorului din Romania

Setari Dragon Star Curier (optional):

- `Enable Dragon Star Curier` = Yes
- `Dragon API Key` = cheia API obtinuta prin pasii de mai jos
- `Dragon Sender Branch ID` = optional; gol sau 0 foloseste contul principal
- `Dragon COD Payment Type` = tipul de ramburs din contract

Pentru cheia API, intra in [myDSC](https://app.dscexpres.ro/login) cu **contul principal al firmei**:

1. Activeaza `Setari > Autentificare in doi pasi`.
2. Deschide `Setari > Acces API` si confirma cu codul din aplicatia de autentificare.
3. Creeaza o cheie pentru magazin, alege expirarea si autorizeaza IP-ul public de iesire al serverului. Cere acest IP furnizorului de hosting.
4. Copiaza cheia in `Dragon API Key` si salveaza. Cheia se afiseaza o singura data in myDSC.

### Reguli de alegere a curierului

In `Courier rules`, alege `Default courier` si adauga reguli cu `Add rule`:
judet, localitate optionala si lista de curieri. Localitatea goala inseamna tot judetul.
Foloseste `Add backup courier` si sagetile pentru ordinea incercarilor.
Apasa `Save rules` pentru salvare.

Se foloseste destinatia livrarii, in ordinea: **localitate → judet → curier implicit**.

## 3. Cum functioneaza AWB

- Pentru livrarea la adresa, curierii sunt incercati in ordinea regulii sau a listei implicite. Se trece la urmatorul numai dupa un refuz eligibil; datele gresite opresc generarea.
- Comanda cu carrier `Sameday Locker` -> AWB se genereaza prin SameDay, cu lockerul selectat in checkout.
- Daca `Auto generate AWB = OFF`, folosesti butonul `Generate AWB` din comanda BO.

## 4. Unde vezi AWB-ul

In pagina comenzii din Back Office, in panelul `Bookurier AWB`:

- numarul de AWB,
- statusul AWB,
- butonul `Download AWB PDF`,
- istoricul curierilor incercati si erorile lor.

La timeout sau rezultat incert, verifica la curier daca AWB-ul exista, apoi inregistreaza rezultatul in panou inainte de o noua incercare. Pentru un AWB GLS recuperat manual, descarca eticheta existenta din MyGLS.

## Probleme frecvente

- Nu apar lockere in checkout: verifica `Enable SameDay = Yes` si ruleaza `Sync SameDay Lockers`.
- Nu se genereaza AWB automat: verifica statusurile din `Auto AWB allowed statuses`.
- O regula pe localitate nu se aplica: verifica judetul si scrierea localitatii din adresa de livrare.
- Statusul AWB ramane generic: completeaza `Bookurier API Key (Tracking)`.

## Requirements / Prerequisites

- PrestaShop `1.7+`, `8.x` sau `9.x`.
- PHP `>= 7.1` (pentru PrestaShop 1.7 recomandat cel putin 7.1).
- Modulul instalat in `modules/bookurier` si activat din Back Office.
- Credentiale Bookurier valide (`API Username`, `API Password`); pentru status tracking: `API Key`.
- Pentru SameDay Locker (optional): credentiale SameDay valide + `Sync SameDay Lockers` rulat cu succes.
- Serverul magazinului trebuie sa permita conexiuni HTTPS outbound catre API-urile curierilor activati.
- Extensia PHP `cURL` activa.
- Tarifele carrier-elor configurate in PrestaShop (`Shipping > Carriers`) conform regulilor magazinului.
