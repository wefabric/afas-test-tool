# AFAS GetConnector-test

Kleine, lokale PHP-applicatie om een koppeling met de AFAS Profit REST API te testen voordat je die echt bouwt. Je vult de gegevens van een app connector in en ziet binnen een minuut of OAuth werkt, of de GetConnector bereikbaar is en welke velden erin zitten. De applicatie:

1. vraagt een OAuth access token aan met de client credentials flow;
2. controleert of de API dat token accepteert;
3. haalt records op uit de ingestelde GetConnector (standaard 5);
4. toont de metadata van de GetConnector (velden, veldtypen, veld-id's);
5. geeft bij fouten een concrete diagnose en zegt wat je bij de AFAS-beheerder moet navragen.

Het is een technische testopstelling, geen productie-integratie. Er is geen database, er wordt niets gesynchroniseerd en er kan niets in AFAS worden gewijzigd.

> **Let op:** standaard verbindt de applicatie met de **productieomgeving**. Heeft de klant een test- of acceptomgeving, test dan bij voorkeur daar eerst (zie `AFAS_ENVIRONMENT_TYPE`).

Dit is een onafhankelijk hulpmiddel. Het is niet gemaakt door en niet verbonden aan AFAS Software.

## Vereisten

* PHP 8.5 met de extensies `curl`, `openssl`, `json` en `session` (standaard aanwezig)
* Composer

Met Laravel Herd is PHP 8.5 beschikbaar als `php85`. Controleer met `php85 -v`.

## Installatie

```bash
git clone https://github.com/wefabric/afas-test-tool.git
cd afas-test-tool
composer install            # met Herd: php85 "$(which composer)" install
cp .env.example .env
```

Vul daarna `.env` in (zie hieronder). `.env` staat in `.gitignore` en buiten de publieke map `public/`.

## Configuratie

| Variabele | Betekenis |
|---|---|
| `AFAS_ENVIRONMENT` | Alleen het **omgevingsnummer**: 5 cijfers (10000 tot en met 99999), bijvoorbeeld `12345`. Heb je een omgevingscode als `O12345AA` gekregen, gebruik dan alleen de vijf cijfers in het midden (`12345`). |
| `AFAS_ENVIRONMENT_TYPE` | `productie` (standaard), `test` of `accept`. Bepaalt de host: `rest`, `resttest` of `restaccept`. In een omgevingscode staat het type in de eerste letter: O voor productie, T voor test, A voor accept. Een O lijkt in veel lettertypen op een 0, dus `012345AA` is vrijwel zeker `O12345AA`. |
| `AFAS_CLIENT_ID` | Client ID van de app connector. |
| `AFAS_CLIENT_SECRET` | Client secret van de app connector. Zet de waarde tussen enkele aanhalingstekens als die tekens als `#`, `$`, `"` of spaties bevat. |
| `AFAS_GETCONNECTOR` | Exacte naam (id) van de GetConnector, inclusief hoofdletters. |
| `AFAS_USE_DPOP` | `false` (standaard) of `true`. Zie [DPoP](#dpop). |

Meer configuratie is niet nodig. Volgens de AFAS-documentatie heeft de client credentials flow geen scope of andere parameters nodig.

Een exportbestand van de GetConnector (`.gcn`) is niet nodig. De metadata die de API live teruggeeft is leidend; een `.gcn`-bestand kun je ernaast leggen om de veldenlijst te vergelijken.

## Lokaal starten

```bash
php -S 127.0.0.1:8000 -t public       # met Herd: php85 -S 127.0.0.1:8000 -t public
```

Open daarna <http://127.0.0.1:8000>.

Gebruik altijd `127.0.0.1` of `localhost`, nooit `0.0.0.0`. De applicatie weigert zelf ook elk verzoek dat niet van de eigen computer komt.

**Herd:** staat de map in een door Herd geparkeerde map (zoals `~/Herd` of `~/Sites`), dan serveert Herd hem mogelijk ook op `http://<mapnaam>.test`. Dat werkt alleen als de site PHP 8.5 gebruikt: voer dan in de projectmap `herd isolate 8.5` uit. Anders meldt Composer dat PHP 8.5 vereist is.

**Toegang vanaf een andere computer:** gebruik een SSH-tunnel naar de machine waarop de applicatie draait, bijvoorbeeld `ssh -L 8000:127.0.0.1:8000 gebruiker@server`, en open dan <http://127.0.0.1:8000> op je eigen computer. Zet de applicatie niet open op een netwerk.

## Hoe de OAuth-flow werkt

AFAS Profit gebruikt OAuth 2.0 (gebaseerd op de OAuth 2.1 Internet-Draft). Voor een koppeling tussen twee systemen zonder ingelogde gebruiker is dat de **client credentials flow** met een **confidential client**. De applicatie werkt dan onder de gebruiker die in Profit bij de app connector is ingesteld.

**Stap 1: token aanvragen.** De applicatie stuurt het client ID en de client secret in de body van een POST-verzoek (methode `client_secret_post`; die werkt in elke Profit-versie):

```http
POST https://12345.rest.afas.online/ProfitRestServices/oauth/token
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials&client_id=<CLIENT_ID>&client_secret=<CLIENT_SECRET>
```

**Stap 2: antwoord verwerken.** AFAS antwoordt met een kortlevend access token:

```json
{ "access_token": "eyJhbGciOi...", "token_type": "Bearer", "expires_in": 3600 }
```

Er is bij deze flow geen refresh token: na afloop vraag je simpelweg een nieuw token aan. Vóór Profit 9 komt `expires_in` als tekst terug, vanaf Profit 9 als getal; de applicatie accepteert beide.

**Stap 3: API aanroepen** met het token in de `Authorization`-header:

```http
GET https://12345.rest.afas.online/ProfitRestServices/connectors/<GETCONNECTOR>?skip=0&take=5
Accept: application/json
Accept-Language: nl-nl
Authorization: Bearer <ACCESS_TOKEN>
```

**Tokenbeheer in deze applicatie.** Elke test vraagt een nieuw token aan en hergebruikt dat binnen dezelfde test zolang het nog minstens 30 seconden geldig is. Tokens worden nergens opgeslagen, ook niet in de sessie, en verdwijnen na het verzoek. Voor een paar handmatige tests is dat de eenvoudigste en veiligste keuze. De echte koppeling moet het token juist wel hergebruiken tot het verloopt, zoals AFAS adviseert.

### DPoP

DPoP (RFC 9449) bindt het access token aan een sleutel die alleen de applicatie bezit, zodat een uitgelekt token onbruikbaar is. Voor een confidential client met client credentials is DPoP bij AFAS **optioneel**. Met `AFAS_USE_DPOP=true`:

1. maakt de applicatie per test een nieuw EC P-256-sleutelpaar aan;
2. stuurt ze bij de tokenaanvraag een ondertekende DPoP-proof mee (`typ: dpop+jwt`, `alg: ES256`, met `jti`, `htm`, `htu`, `iat`);
3. antwoordt AFAS eerst met `use_dpop_nonce` en een `DPoP-Nonce`-header; de applicatie herhaalt het verzoek dan één keer met die nonce (dit voorschrift geldt voor de hele server);
4. krijgt ze een token met `token_type: DPoP` terug;
5. stuurt ze bij elke API-aanroep `Authorization: DPoP <token>` en een nieuwe proof met daarin ook `ath` (hash van het token).

In het resultaat zie je of het token echt aan de sleutel is gebonden: de claim `cnf.jkt` in het token moet gelijk zijn aan de thumbprint van de eigen sleutel.

## De drie tests en hoe je de resultaten leest

Elke test toont onderaan alle HTTP-verzoeken die naar AFAS zijn gestuurd, met status en duur.

### 1. Test OAuth-verbinding

* **Authenticatie geslaagd:** het tokenendpoint gaf een token uit. Je ziet `token_type`, de geldigheidsduur, een gemaskeerde versie van het token en, als het token een JWT is, de claims `iss`, `aud`, `exp`, `iat`, `nbf`, `scope` en `cnf`.
* **Klokverschil met AFAS:** verschil tussen de eigen klok en de `Date`-header van AFAS. Meer dan 30 seconden kan DPoP verstoren.
* **API-controle met het token:** de applicatie roept daarna `GET /metainfo` aan. Daarmee zie je of de API het token accepteert, onder welke app connector en autorisatiegroep het draait en of de ingestelde GetConnector aan de app connector gekoppeld is.

### 2. GetConnector testen

* Standaard 5 records (`take`), maximaal 100. `skip` kan tot 5000, zodat je kunt bladeren met **Vorige pagina** en **Volgende pagina**. De applicatie haalt nooit automatisch meer pagina's op en gebruikt nooit `skip=-1&take=-1`.
* **Sorteer op** vult `orderbyfieldids`. AFAS schrijft een sortering voor bij skip en take, anders kan de volgorde per aanroep verschillen. Gebruik een uniek veld uit de metadata (kolom `id`); zet er een `-` voor voor aflopend, en scheid meerdere velden met komma's.
* **Records:** tabel met de opgehaalde records. Lange waarden zijn ingekort, de volledige waarde staat in de tooltip en in de JSON-response.
* **Velden in dit antwoord:** per veld de JSON-typen, hoe vaak het gevuld is en een voorbeeldwaarde. Datums komen van AFAS als `2026-11-01T00:00:00Z`; volgens AFAS moet je de `Z` negeren, want de tijd is altijd Amsterdamse tijd.
* **Volledige JSON-response:** het ruwe antwoord, netjes opgemaakt.

### 3. Metadata bekijken

Roept `GET /metainfo/get/<GETCONNECTOR>` aan en toont alle velden. `id` is de naam in de JSON-response en de waarde voor sorteren en filteren; `fieldId` is de veldidentificatie in Profit; verder `label`, `dataType`, `length`, `controlType`, `decimals` en eventuele extra eigenschappen, zoals waarden uit een gekoppelde codetabel.

## Foutmeldingen interpreteren

Bij een fout toont de applicatie een titel, een uitleg, wat je kunt doen, de technische details (status, AFAS-foutcode, `externalMessage`, `profitLogReference`, `WWW-Authenticate`) en de response-body met gevoelige waarden verborgen.

| Situatie | Wat je ziet | Wat te doen |
|---|---|---|
| Verkeerd omgevingsnummer of omgevingstype | "Host niet gevonden" of een 404 op het tokenendpoint | Controleer `AFAS_ENVIRONMENT` (5 cijfers) en `AFAS_ENVIRONMENT_TYPE`. |
| Ongeldig client ID of secret | `invalid_client` (HTTP 400) | Controleer `.env`. Vraag of de secret nog geldig is: vanaf Profit 9 verlopen secrets (standaard na 180 dagen). |
| Client credentials niet toegestaan | `unauthorized_client` of `unsupported_grant_type` | Vraag de beheerder de app connector als confidential client met client secret in te richten. |
| Token afgewezen door de API | HTTP 401 met `Bearer error="invalid_token"` | Vraag of de app connector op OAuth of Hybride staat. Vereist de app connector DPoP, zet dan `AFAS_USE_DPOP=true`. |
| DPoP-fout | `invalid_dpop_proof` of blijvend `use_dpop_nonce` | Controleer de systeemklok; test ter vergelijking met `AFAS_USE_DPOP=false`. |
| IP-restrictie | HTTP 403 | Laat het publieke IP-adres van deze computer toevoegen aan de app connector. |
| GetConnector bestaat niet of is niet gekoppeld | HTTP 404, of HTTP 500 met "GetConnector niet ondersteund voor deze app of de gebruiker is niet geautoriseerd" | De applicatie controleert dan automatisch via `/metainfo` of de GetConnector in de lijst van de app connector staat, ook bij een afwijkende schrijfwijze. |
| GetConnector geblokkeerd | HTTP 500 "Deze GetConnector (definitie) is geblokkeerd" | Laat de beheerder de GetConnector deblokkeren. |
| Onbekend sorteerveld | HTTP 500 "Connector-veld '...' niet gevonden" | Gebruik een `id` uit de metadata. |
| Te veel verzoeken | HTTP 429, eventueel met `Retry-After` | Even wachten. De applicatie probeert niet automatisch opnieuw. |
| Fout in Profit | HTTP 500 met `externalMessage` en `profitLogReference` | Geef de beheerder de logboekreferentie: daarmee staat de volledige fout in het omgevingslogboek. |
| Onderhoud of storing | HTTP 503, eventueel met `retry_after` | Controleer afasstatus.nl en probeer het later. |
| Time-out (60 seconden) | "Time-out" zonder HTTP-status | AFAS verwerkt het verzoek mogelijk nog. Wacht enkele minuten en verlaag de take. |
| TLS-fout | "TLS-fout" | Controleer de CA-bundel van PHP (`curl.cainfo`). Certificaatcontrole staat altijd aan. |

Technische fouten worden ook gelogd in `var/log/afas-test.log`, zonder credentials, tokens, response-bodies of recordgegevens.

## Wat je bij de AFAS-beheerder navraagt

Lukt de verbinding niet, vraag dan:

1. Wat is het **omgevingsnummer** en het **omgevingstype** (productie, test of accept)? Is er een testomgeving waarop je eerst kunt testen?
2. Staat het authenticatietype van de app connector op **OAuth** of **Hybride**?
3. Is de app connector ingericht als **confidential client met client secret**, zodat de client credentials flow is toegestaan?
4. Is de client secret nog geldig, en wanneer verloopt hij (vanaf Profit 9)?
5. Is de GetConnector **toegevoegd aan deze app connector**, en wat is de exacte naam?
6. Heeft de gebruiker of autorisatiegroep van de app connector rechten op de gegevens in de GetConnector?
7. Zijn er **IP-restricties** ingesteld? Zo ja, welk IP-adres moet worden toegevoegd?
8. Vereist de app connector **DPoP**?
9. Bij een HTTP 500: wat staat er bij de getoonde **logboekreferentie** in het omgevingslogboek?

## Beveiliging

* Alleen bereikbaar vanaf de eigen computer: verzoeken van een ander IP-adres of met een onbekende `Host`-header (bescherming tegen DNS-rebinding) krijgen HTTP 403.
* Credentials staan alleen in `.env`, buiten `public/`. Client secret, tokens en DPoP-proofs gaan nooit naar de browser; het client ID en het token worden alleen gemaskeerd getoond. Ook in foutmeldingen en logs worden ze vervangen door `[verborgen]`.
* Gevoelige parameters zijn gemarkeerd met `#[\SensitiveParameter]`, zodat ze niet in stacktraces verschijnen.
* Alleen GET-verzoeken naar de API. Het enige POST-verzoek gaat naar het tokenendpoint; de HTTP-client weigert elke andere POST en elk verzoek buiten de ingestelde omgeving (`https://<omgevingsnummer>.<rest|resttest|restaccept>.afas.online/ProfitRestServices/`).
* Alleen de ingestelde GetConnector en `/metainfo`; er is geen vrije invoer van endpoints. Sorteervelden worden gevalideerd.
* Maximaal 100 records per verzoek, maximaal skip 5000, geen automatische paginering of herhaalpogingen, minimaal 2 seconden tussen twee tests, time-out van 60 seconden en antwoorden van maximaal 10 MB.
* TLS-certificaten worden altijd gecontroleerd en doorverwijzingen worden niet gevolgd.
* Formulieren zijn beveiligd met een CSRF-token; de pagina stuurt een strikte Content-Security-Policy mee en bevat geen JavaScript.
* API-responses worden niet naar bestanden of logs geschreven.

## Projectstructuur

```text
public/index.php           Webinterface: CSRF en afhandeling van de drie tests
templates/                 HTML van de pagina en de resultaten
src/LocalAccess.php        Alleen verzoeken vanaf de eigen computer toestaan
src/Config.php             Laden en valideren van .env
src/EnvironmentType.php    Productie, test of accept, en de bijbehorende host
src/OAuthClient.php        Client credentials flow, tokenbeheer, DPoP-nonce
src/AfasClient.php         GetConnector, metadata en /metainfo (alleen GET)
src/HttpClient.php         cURL met TLS-controle, time-outs en host-/methodebeperking
src/DpopKey.php            DPoP-sleutel en ES256-proofs
src/AfasException.php      Vertaling van fouten naar diagnose en advies
src/TestRunner.php         Voert de drie tests uit en bereidt de resultaten voor
src/Secrets.php, Log.php   Maskeren van gevoelige waarden en foutlog
tests/Mock/server.php      Nagebootste AFAS-API voor de tests
tests/Unit, tests/Feature  De tests zelf
```

## Ontwikkelen en testen

```bash
composer test               # met Herd: php85 "$(which composer)" test
```

De tests maken geen verbinding met AFAS en hebben geen `.env` nodig. Ze starten zelf een nagebootste AFAS-API op een vrije poort van `127.0.0.1`. Die volgt de AFAS-documentatie voor het tokenendpoint, DPoP, GetConnectors en metainfo, en controleert DPoP-proofs met een losse JWT-bibliotheek ([firebase/php-jwt](https://github.com/firebase/php-jwt)).

Wat de tests controleren:

* **Configuratie:** validatie van alle variabelen, de host per omgevingstype en de suggesties bij een omgevingscode als `O12345AA`.
* **OAuth:** de tokenaanvraag (`client_secret_post`, form-encoded, geen scope), de controle via `/metainfo`, en DPoP met beide nonce-uitdagingen en een token dat aan de sleutel gebonden is.
* **GetConnector en metadata:** paginering, sortering, veldanalyse en de diagnose bij 404, 429, 500 (niet gekoppeld, geblokkeerd, onbekend veld) en 503.
* **Beveiliging:** de HTTP-client weigert andere hosts, `http` in plaats van `https` en POST buiten het tokenendpoint; alleen lokale verzoeken worden toegelaten; en in de gerenderde pagina en de log staan nooit client ID, client secret, tokens of DPoP-proofs.

GitHub Actions draait bij elke push dezelfde tests op PHP 8.5.

## Bronnen

* [AFAS: Authenticatie op de Profit API](https://docs.afas.help/profit/nl/authentication)
* [AFAS: GetConnector](https://docs.afas.help/profit/nl/get-connector)
* [AFAS: Fouten verhelpen](https://docs.afas.help/profit/nl/troubleshooting)
* [AFAS: Opbouw request URL en omgevingstypes](https://docs.afas.help/profit/nl/concepts)
* De bron van deze documentatie staat ook als Markdown op GitHub: [AFASSoftware/OASContent](https://github.com/AFASSoftware/OASContent/tree/main/markdownpages/profit/nl)

## Licentie

MIT, zie [LICENSE](LICENSE). AFAS en Profit zijn namen van AFAS Software; dit project gebruikt ze alleen om aan te geven met welke API het werkt.
