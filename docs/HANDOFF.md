# HANDOFF — com_jsecdash

## 6/12/2026
**Έγινε**
- Διορθώθηκε το κείμενο εμβέλειας του File Scanner (`COM_JSECDASH_SCANNER_SCOPE_NOTE` και docblock του `ScannerModel`):
  έλεγε ότι εξαιρούνται τα vendor, ενώ σαρώνονται οι βιβλιοθήκες μέσα σε extensions (π.χ. `com_akeebabackup/vendor`).
  Τώρα λέει ότι εξαιρούνται ο core φάκελος `libraries`, το `media` και τα `cache`/`tmp`/`logs`.
- Γραμμή στο `CHANGELOG.md` κάτω από `[Unreleased]`.
- Δοκιμάστηκε στο mariakappa.com (J6): το νέο κείμενο φαίνεται στο Scanner.
- Φτιάχτηκαν `AGENTS.md`, `CLAUDE.md`, αυτό το αρχείο.

**Commit:** στο `main` (από το branch `fix/scanner-scope-note`), χωρίς push.

**Επόμενο βήμα:** push· αν θέλουμε να φτάσει στα sites, release 1.1.4 κατά το `docs/RELEASING.md`.
