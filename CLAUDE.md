# php-fsrs

Eine eigenständige PHP-Portierung des **Free Spaced Repetition Scheduler (FSRS),
Version 6**. Öffentliche Bibliothek, MIT-Lizenz, installierbar via Composer.

Diese Bibliothek ist **nur der Scheduler**. Sie kennt keine Datenbank, kein HTTP,
keine Nutzer und keine Karteninhalte. Sie bekommt einen Gedächtniszustand und
eine Bewertung und gibt einen neuen Gedächtniszustand zurück. Mehr nicht.

## Vor der ersten Session ausfüllen

- Minimale PHP-Version: `8.2`
- GitHub-Handle: `ChristianHoenes`
- Composer-Vendor: `christianhoenes`

---

## Fachlicher Kern

FSRS modelliert pro Karte einen Gedächtniszustand aus drei Größen:

- **Stability (S)** – wie viele Tage die Erinnerung hält. Ändert sich nur bei
  einem Review.
- **Difficulty (D)** – wie schwer die Karte für diesen Lernenden ist, Skala 1–10.
  Ändert sich nur bei einem Review.
- **Retrievability (R)** – aktuelle Abrufwahrscheinlichkeit, 0–1. Ergibt sich
  aus S und verstrichener Zeit, wird **immer berechnet, nie gespeichert**.

FSRS-6 verwendet 21 trainierbare Parameter.

**Der Optimizer ist ausdrücklich nicht Teil dieser Bibliothek.** Das Training
der 21 Parameter erfordert Gradientenabstieg und gehört nach Python oder Rust.
Wir nehmen Parameter entgegen, wir erzeugen sie nicht. Das im README klar sagen,
damit niemand es als fehlendes Feature meldet.

## Autoritative Quellen – Formeln nie aus dem Gedächtnis schreiben

Die FSRS-Formeln haben sich über die Versionen v4, v4.5, v5 und v6 mehrfach
geändert, besonders die Vorzeichenkonvention beim `decay`-Parameter und die
Behandlung von Same-Day-Reviews. Im Netz kursieren alle Generationen
nebeneinander und sehen einander zum Verwechseln ähnlich.

**Regel: Vor dem Implementieren einer Formel die Quelle abrufen und die
Herkunft im Docblock der Methode vermerken.**

- Formeln: https://github.com/open-spaced-repetition/awesome-fsrs/wiki/The-Algorithm
- Erklärung dazu: https://expertium.github.io/Algorithm.html
- Referenzimplementierung: https://github.com/open-spaced-repetition/py-fsrs
- Benchmark/Einordnung: https://github.com/open-spaced-repetition/srs-benchmark

FSRS-6 Default-Parameter (Stand der Wiki, gegenprüfen):

```
0.212, 1.2931, 2.3065, 8.2956, 6.4133, 0.8334, 3.0194, 0.001,
1.8722, 0.1666, 0.796, 1.4835, 0.0614, 0.2629, 1.6483, 0.6014,
1.8729, 0.5425, 0.0912, 0.0658, 0.1542
```

Die ersten vier Werte sind die initialen Stabilitäten für Again/Hard/Good/Easy.

Bestehende PHP-Pakete (`devdch/fsrs`, `scottlaurent/fsrs`) dürfen als Referenz
gelesen werden. Sie sind kaum gepflegt und teils noch auf 19 Parametern
(FSRS-5). Wenn Code übernommen wird, siehe Abschnitt Lizenz.

## Designprinzipien

1. **Rein und zustandslos.** Kein globaler Zustand, keine Singletons, keine
   Seiteneffekte. Gleicher Input, gleicher Output.
2. **Unveränderliche Wertobjekte.** `Card` wird nie mutiert; Methoden geben eine
   neue Instanz zurück. `readonly` nutzen.
3. **Keine Abhängigkeiten** außer PHP selbst. Auch nicht für Datumsarithmetik –
   `DateTimeImmutable` reicht.
4. **Alles in UTC.** Zeitzonen sind Sache der aufrufenden Anwendung. Die
   Bibliothek nimmt UTC entgegen und gibt UTC zurück.
5. **Retrievability zu beliebigem Zeitpunkt.** Es muss möglich sein, R für ein
   *zukünftiges* Datum zu berechnen, ohne die Karte anzufassen. Anwendungen
   brauchen das, um vor einem Prüfungstermin zu priorisieren.
6. **Fuzzing abschaltbar.** Standardmäßig an, aber deterministisch
   deaktivierbar – sonst sind Tests nicht reproduzierbar.

Aus Prinzip 1 und 2 folgt der „Cram-Modus" von selbst: Wer die zurückgegebene
Karte verwirft, hat den Zustand nicht verändert. Die Bibliothek braucht dafür
keinen eigenen Modus. Das gehört ins README, weil es der häufigste Anwendungsfall
in Schul- und Prüfungskontexten ist.

## Öffentliche API (Entwurf)

```php
$scheduler = new Scheduler(Parameters::default());

$card = Card::new();
$result = $scheduler->review($card, Rating::Good, $now);   // ReviewResult
$result->card;                                              // neue Karte
$result->log;                                               // ReviewLog

$scheduler->preview($card, $now);                           // alle vier Ausgänge
$scheduler->retrievabilityAt($card, $anyDateTime);          // float 0..1
```

`Rating` und `State` als Enums. `Parameters` validiert die Arraylänge (21) und
den Wertebereich beim Konstruieren, nicht erst beim Rechnen.

## Tests

Der Scheduler wird gegen Referenz-Testvektoren aus `py-fsrs` verifiziert:
gleiche Startkarte, gleiche Rating-Sequenz, gleiche Zeitstempel, Vergleich der
resultierenden Intervalle. Enge Toleranz. Fuzzing dabei aus.

Zusätzlich Property-Tests: S wächst nach `Good` monoton, D bleibt in [1, 10],
R ist monoton fallend in der Zeit, `due` liegt nie vor `last_review`.

Zielwerte für ein öffentliches Repo: PHPUnit, PHPStan Level max, PSR-12,
GitHub Actions gegen alle unterstützten PHP-Versionen. Semantic Versioning,
`CHANGELOG.md` ab dem ersten Tag.

## Lizenz

MIT. Passt zum FSRS-Ökosystem und zu Composer.

**Wichtig, falls Code aus `py-fsrs` oder einer anderen Implementierung
übernommen wird:** Diese stehen unter MIT, und MIT verlangt, dass der
ursprüngliche Copyright-Vermerk erhalten bleibt. Eine Portierung ist ein
abgeleitetes Werk. Dann gehört ein entsprechender Hinweis in die `LICENSE` oder
eine `NOTICE`-Datei. Wird ausschließlich anhand der veröffentlichten Formeln
implementiert, ist die Lage entspannter – mathematische Verfahren als solche
sind nicht urheberrechtlich geschützt. Im Zweifel: Vermerk aufnehmen, kostet
nichts. (Keine Rechtsberatung; im Ernstfall jemanden fragen, der das darf.)

Unabhängig davon gehört ins README eine Danksagung an Jarrett Ye und die
Open-Spaced-Repetition-Community. Das ist in diesem Ökosystem Konvention.

## Privatsphäre – vor dem ersten Push prüfen

Das Repo ist öffentlich. Git speichert in **jedem** Commit dauerhaft Name und
E-Mail des Autors. Nachträglich zu ändern bedeutet History-Rewrite.

1. In den GitHub-Einstellungen „Keep my email addresses private" aktivieren.
   Man erhält eine Adresse der Form `ID+handle@users.noreply.github.com`.
2. Diese Adresse **repo-lokal** setzen, bevor der erste Commit entsteht:
   `git config --local user.email "…@users.noreply.github.com"`
   `git config --local user.name "handle"`
3. Vor dem Öffentlichmachen kontrollieren:
   `git log --format='%an <%ae> | %cn <%ce>' | sort -u`
   Steht dort eine echte Adresse, History rewriten oder frisch anfangen.
4. `LICENSE`: Copyright-Zeile auf den GitHub-Handle statt auf den Klarnamen.
5. `composer.json`: Das `authors`-Feld ist optional. Weglassen oder Handle plus
   Noreply-Adresse.
6. `SECURITY.md` und `CODE_OF_CONDUCT.md` verlangen üblicherweise eine
   Kontaktadresse. Stattdessen GitHubs Private Vulnerability Reporting
   aktivieren und darauf verweisen – keine E-Mail-Adresse im Klartext.
7. Keine Testfixtures mit echten Lerndaten, keine Screenshots mit Schülernamen,
   keine `.env`. Eine `.gitignore` gehört in den ersten Commit, nicht in den
   zweiten.

## Scope – was hier nicht hineingehört

Kein Parameter-Optimizer, keine Datenbankanbindung, kein Anki-Import, keine
Karten- oder Deckverwaltung, keine HTTP-Schicht. All das lebt in der
konsumierenden Anwendung. Wenn eine Idee „nützlich, aber nicht Scheduling" ist,
gehört sie nicht hierher.

## Arbeitsweise

- Kleine, nachvollziehbare Schritte. Nach jedem Teilschritt Tests laufen lassen.
- Bei Unsicherheit über eine Formel: nachschlagen, nicht raten. Lieber
  nachfragen als eine plausibel aussehende Gleichung erfinden – ein falscher
  Exponent fällt monatelang nicht auf und ruiniert still alle Lernstände jeder
  Anwendung, die diese Bibliothek einsetzt.
- Öffentliche API ab v1.0.0 stabil halten. Breaking Changes brauchen einen
  Major-Bump.

## Versionierung

Semantic Versioning, verbindlich ab `v1.0.0`. Bis dahin (`0.x.y`):

- **PATCH** (`0.1.x`): Bugfixes, interne Refactorings, Doku, zusätzliche
  Tests – alles ohne Änderung der öffentlichen API-Signaturen.
- **MINOR** (`0.x.0`): Neue Features, zusätzliche öffentliche Methoden/Klassen
  und – weil die API vor `v1.0.0` explizit nicht stabil ist – auch Breaking
  Changes. Trotzdem im `CHANGELOG.md` klar als „Changed"/„Removed" markieren,
  nicht stillschweigend unter „Added" verstecken.
- Startpunkt ist `0.1.0`, kein separates `0.0.x`-Schema.

Ab `v1.0.0` gilt striktes SemVer: **MAJOR** nur für Breaking Changes,
**MINOR** für rückwärtskompatible neue Features, **PATCH** für Bugfixes. Der
`v1.0.0`-Tag ist ein bewusster Schritt, kein automatischer – erst setzen,
wenn die öffentliche API (`Scheduler`, `Card`, `Parameters`, `Rating`,
`State`, `ReviewLog`, `ReviewResult`) stabil genug ist, dass Breaking Changes
danach seltene Ausnahmen bleiben sollen.

Jeder Tag bekommt vorher einen `CHANGELOG.md`-Eintrag mit Datum;
`[Unreleased]` bleibt der Sammelpunkt für alles, was noch nicht getaggt ist.
