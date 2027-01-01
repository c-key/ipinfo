# Entwicklung und Prüfungen

PHP muss nicht installiert sein. Container mit allen Werkzeugen bauen und öffnen (PowerShell):

```powershell
docker build -f docker/Dockerfile --target tools -t ipinfo-tools .
docker run --rm -it -v "${PWD}:/app" -v ipinfo-vendor:/app/vendor ipinfo-tools bash
```

Darin einmal `composer install --no-plugins --no-scripts`, danach:

| Befehl | Prüft |
| --- | --- |
| `composer test` | PHPUnit |
| `composer quality:audit` | bekannte Lücken in den Werkzeugen |
| `composer quality:phpstan` | Typen, Level 8 |
| `composer quality:style` | PSR-12, Komplexität bis 10 |
| `composer quality:layers` | Schichten nach `deptrac.yaml` |
| `composer quality:taint` | ungeprüfte Eingaben mit Psalm |
| `composer quality:mutation` | Aussagekraft der Tests, mindestens 85 % |
| `node --test "tests/js/*.test.mjs"` | Texte und Ablauf der HTML-Seite, braucht Node ab 22 statt des Containers |
| `bash tools/smoke.sh` | `.htaccess`, Kopfzeilen, HTML-Seite und `mod_unique_id`, braucht den laufenden Container aus dem [README](../README.md#lokal-starten) |

Die CI führt alles bei jedem Push aus, die Tests mit PHP 8.5 und 8.6. Dazu sucht gitleaks nach Schlüsseln in der Git-Historie. Alles blockiert.

## Regeln

- Code, Kommentare und Commits sind englisch, die Doku deutsch.
- PHP-Dateien beginnen mit `declare(strict_types=1);`. Klassen in `src/` sind `final readonly`.
- Texte der Seite gibt es deutsch und englisch. Feste Texte stehen in `index.html` und `en.html`, alle anderen in `public/texts.js`.
- Tests laden nichts aus dem Internet. `DataUpdate` bekommt dafür die Downloadfunktion übergeben.
- Nur `Request` liest `$_SERVER`. Die Uhrzeit kommt als Parameter, damit Tests nicht davon abhängen.
- GitHub Actions sind auf Commit-SHAs festgelegt, Container-Images auf ihren Digest. Dependabot schlägt monatlich Updates vor.
- Die Betreffzeile eines Commits ist ein englischer Imperativ.
