# H5P Results Transfer – Moodle-Plugin

[![Moodle Plugin CI](https://github.com/barry156/Quiz-result-transfer/actions/workflows/ci.yml/badge.svg)](https://github.com/barry156/Quiz-result-transfer/actions/workflows/ci.yml)

Lokales Moodle-Plugin (`local_h5p_results_transfer`), mit dem eine **externe Anwendung** die Ergebnisse von H5P-Quizzen an Moodle übermittelt. Die Lernenden bearbeiten die H5P-Inhalte außerhalb von Moodle; die Ergebnisse landen trotzdem als Versuch in der H5P-Aktivität und als Bewertung im Moodle-Gradebook.

## Warum ein eigenes Plugin?

Moodle bringt mit `core_xapi_statement_post` bereits einen xAPI-Endpunkt mit. Dieser akzeptiert aber nur Statements **der angemeldeten Person selbst**. Eine externe Anwendung, die mit einem Systemkonto für viele Lernende Ergebnisse meldet, kann ihn deshalb nicht nutzen.

Das Plugin schließt diese Lücke, ohne die Bewertung selbst nachzubauen:

1. Das Systemkonto ruft den Webservice `local_h5p_results_transfer_submit_statements` auf.
2. Das Plugin prüft Berechtigung, Aktivität und Statements.
3. Die Activity-IDs der externen Anwendung werden auf die H5P-Aktivität in Moodle umgeschrieben (`?subContentId=` für einzelne Fragen bleibt erhalten).
4. Speicherung, Versuche und Bewertung übernimmt der offizielle xAPI-Handler von `mod_h5pactivity`.

## Sicherheit

- Eigene Capability `local/h5p_results_transfer:submit` (Kontext: Aktivität), standardmäßig **keiner Rolle** zugewiesen
- Der Webservice ist nach der Installation **deaktiviert** und nur für **autorisierte Benutzer** freigeschaltet
- Kontextprüfung (`validate_context`) und Parameter-Validierung für jeden Aufruf
- Ergebnisse werden nur für Lernende gespeichert, die in den Kurs eingeschrieben sind und die Aktivität abgeben dürfen
- Höchstens 100 Statements pro Anfrage
- Fehlerhafte Statements werden einzeln abgelehnt (mit Begründung), gültige im selben Aufruf trotzdem gespeichert

## Voraussetzungen

- Moodle 4.5 LTS oder 5.0
- PHP 8.1 oder höher

## Installation

```bash
cd /pfad/zu/moodle/local
git clone https://github.com/barry156/Quiz-result-transfer.git h5p_results_transfer
```

Danach in Moodle unter *Website-Administration → Mitteilungen* die Installation abschließen.

## Einrichtung

1. **Webservices aktivieren** und das REST-Protokoll einschalten.
2. Einen Benutzer für die externe Anwendung anlegen (z. B. `h5p-integration`).
3. Eine Rolle „H5P-Integration“ im Systemkontext anlegen mit
   `local/h5p_results_transfer:submit`, `moodle/course:view` und `mod/h5pactivity:view`, und sie dem Benutzer zuweisen.
4. Unter *Externe Webservices* den Dienst **H5P results transfer** aktivieren und den Benutzer als autorisierten Benutzer hinzufügen.
5. Für den Benutzer ein Token für diesen Dienst erstellen.
6. In der H5P-Aktivität muss die **Bewertungsverfolgung** aktiviert sein.

## Verwendung

`cmid` ist die ID der H5P-Aktivität (in der URL `mod/h5pactivity/view.php?id=…`). Die Lernenden werden über ihre E-Mail-Adresse (`mbox`) erkannt.

```bash
curl https://moodle.example.com/webservice/rest/server.php \
  -d wstoken=TOKEN \
  -d wsfunction=local_h5p_results_transfer_submit_statements \
  -d moodlewsrestformat=json \
  -d cmid=42 \
  --data-urlencode 'statements=[{
    "actor":  {"objectType": "Agent", "mbox": "mailto:lea@example.com"},
    "verb":   {"id": "http://adlnet.gov/expapi/verbs/completed"},
    "object": {"objectType": "Activity", "id": "https://h5p.example.com/content/7"},
    "result": {"completion": true, "success": true, "score": {"min": 0, "max": 4, "raw": 3, "scaled": 0.75}}
  }]'
```

Antwort:

```json
{
  "accepted": 1,
  "statements": [{ "index": 0, "accepted": true, "error": "" }]
}
```

Ein Statement ohne `subContentId` beginnt einen neuen Versuch; folgende Statements mit `?subContentId=…` in der Activity-ID werden diesem Versuch als Einzelfragen zugeordnet. Berücksichtigt werden – wie in Moodle selbst – die Verben `answered` und `completed` mit einem `result`.

## Tests und Qualität

- PHPUnit-Tests in `tests/external/` (Speicherung und Bewertung, fehlende Berechtigung, nicht eingeschriebene oder unbekannte Lernende, deaktivierte Bewertungsverfolgung, falscher Aktivitätstyp, ungültiges JSON, Größenlimit)
- GitHub Actions mit [moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci): PHP-Lint, Moodle Code Checker, PHPDoc, Plugin-Validierung und PHPUnit gegen Moodle 4.5 und 5.0 mit PostgreSQL und MariaDB

```bash
# in einer Moodle-Installation mit eingerichteter PHPUnit-Umgebung
vendor/bin/phpunit --testsuite local_h5p_results_transfer_testsuite
```

## Änderungen in Version 2.0

Version 1 hat nur die Kurs-ID zur H5P-Datei ermittelt, aber keine Ergebnisse gespeichert, und enthielt keine Berechtigungsprüfung. Version 2 ist eine vollständige Neuentwicklung:

- Ergebnisse werden tatsächlich gespeichert und bewertet
- Berechtigungen, Kontextprüfung und deaktivierter Dienst als Standard
- Aktuelle Moodle-API (`core_external`, Autoloading in `classes/`), Privacy-API
- Die Funktion `local_h5p_results_transfer_update_results` wurde durch `local_h5p_results_transfer_submit_statements` ersetzt

## Lizenz

GNU GPL v3 oder später, wie Moodle selbst.
