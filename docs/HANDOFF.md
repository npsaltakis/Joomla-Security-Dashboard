# HANDOFF — com_jsecdash

## 6/12/2026
**Έγινε**
- Διορθώθηκε το κείμενο εμβέλειας του File Scanner (`COM_JSECDASH_SCANNER_SCOPE_NOTE` και docblock του `ScannerModel`):
  έλεγε ότι εξαιρούνται τα vendor, ενώ σαρώνονται οι βιβλιοθήκες μέσα σε extensions (π.χ. `com_akeebabackup/vendor`).
  Τώρα λέει ότι εξαιρούνται ο core φάκελος `libraries`, το `media` και τα `cache`/`tmp`/`logs`.
- Γραμμή στο `CHANGELOG.md` κάτω από `[Unreleased]`.
- Δοκιμάστηκε στο mariakappa.com (J6): το νέο κείμενο φαίνεται στο Scanner.
- Φτιάχτηκαν `AGENTS.md`, `CLAUDE.md`, αυτό το αρχείο.

**Χωρίς commit:** `language/en-GB/com_jsecdash.ini`, `src/Model/ScannerModel.php`, `CHANGELOG.md`, `AGENTS.md`, `CLAUDE.md`, `docs/HANDOFF.md`.

**Επόμενο βήμα:** commit, και αν θέλουμε να φτάσει στα sites, release 1.1.4 κατά το `docs/RELEASING.md`.
