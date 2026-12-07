# CLAUDE.md — sacda_ocr (isle-ocr)

Small Drupal 11 module, a git submodule of the `isle` repo at
`drupal/rootfs/var/www/drupal/web/modules/custom/sacda_ocr`. It decides per item
whether OCR runs and in which languages, from the item's metadata. The parent repo's
CLAUDE.md has the project-wide rules.

## How it works

- `sacda_ocr.module` swaps the class of Islandora's `generate_ocr_derivative` action
  (`hook_action_info_alter`) for `src/Plugin/Action/MetadataOcrDerivative.php`. All
  existing OCR actions (text and hOCR, images and PDFs) use it; action config is unchanged.
- **Whether to OCR:** `field_ocr` "always"/"never" on the item wins (set at ingest);
  else Page and Digital Document models always; else Image items whose resource type is
  a text type (`TEXT_RESOURCE_TYPES`, matched by LOC code or name); else nothing.
  Still Image and Photograph are left out on purpose — set `field_ocr` to "always" on
  posters and captioned photos.
- A skip throws `IslandoraDerivativeException`, which Islandora logs at info level and
  treats as "no message", so no job is queued.
- **Languages:** `field_language` terms, by their ISO 639-2 authority link, become
  Tesseract codes (`LANGUAGE_CODES` maps 639-2/B to model names) passed as one `-l code`
  flag each — scyllaridae rejects `+` in args. hypercube (SACDA libvips build) adds
  English, drops models it lacks, and probes on its own when no non-English language is given.

## Working on it

- No build step. Depends on `islandora_text_extraction`. After changes: `drush cr`.
- To re-run OCR on existing items, use the parent repo's derivative scripts (switch to
  user 1 first; anonymous PUTs 403).
- Push here first, then bump the pointer in the parent repo. Never add AI attribution
  to commits.
