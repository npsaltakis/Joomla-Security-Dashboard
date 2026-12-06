# HANDOFF — com_jsecdash

## 6/12/2026 — release 1.1.4
**Έγινε**
- Διορθώθηκε το κείμενο εμβέλειας του File Scanner (`COM_JSECDASH_SCANNER_SCOPE_NOTE` και docblock του `ScannerModel`):
  έλεγε ότι εξαιρούνται τα vendor, ενώ σαρώνονται οι βιβλιοθήκες μέσα σε extensions (π.χ. `com_akeebabackup/vendor`).
  Τώρα λέει ότι εξαιρούνται ο core φάκελος `libraries`, το `media` και τα `cache`/`tmp`/`logs`.
- **Release 1.1.4** κατά το `docs/RELEASING.md`: εκδόσεις στα 4 manifests (και του task plugin), CHANGELOG, `updates/pkg_jsecdash.xml`
  με sha256/sha384 του zip του CI, tag `v1.1.4`. Όλα στο `main` και pushed· το GitHub Release έχει τα 4 zip.
- Δοκιμάστηκε στο mariakappa.com (J6): αναβάθμιση 1.1.3 → 1.1.4 με το zip του CI, κρατήθηκαν ρυθμίσεις και δεδομένα.
- Φτιάχτηκαν `AGENTS.md`, `CLAUDE.md`, αυτό το αρχείο.

**Προσοχή:** το `build/build.ps1` με Windows PowerShell 5.1 βγάζει zip με `\` στις διαδρομές, και το Joomla αρνείται να το
εγκαταστήσει. Θέλει pwsh 7 (όπως στο CI). Για τα releases χρησιμοποιείται πάντα το zip του CI.

**Επόμενο βήμα:** τίποτα ανοιχτό. Τα sites θα δουν την 1.1.4 στο System → Update → Extensions.

## 6/12/2026 — case-sensitive filepath
- Bug: baseline → HTTP 500 σε Linux όταν δύο αρχεία διαφέρουν μόνο στα κεφαλαία (π.χ. Falang `router.php`/`Router.php` στο mariakappa live):
  το UNIQUE `filepath` είχε collation χωρίς διάκριση πεζών/κεφαλαίων.
- Διόρθωση: `filepath` → `utf8mb4_bin` στο `install.mysql.utf8.sql` και νέο `plugins/system/jsecdash/sql/updates/mysql/1.1.5.sql`.
  Δοκιμάστηκε σε MariaDB (DDEV mariakappa): πριν συγκρούονταν, μετά μπαίνουν και τα δύο.
- CHANGELOG κάτω από `[Unreleased]`. **Χωρίς commit.** Επόμενο: commit + release 1.1.5 (το SQL τρέχει μόνο όταν η έκδοση γίνει 1.1.5).
