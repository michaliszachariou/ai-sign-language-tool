# AI Sign Language Tool

A WordPress plugin that adds a click-to-sign layer to a website and LearnDash
platform. A visitor clicks any paragraph, selects text, or presses one button,
and an avatar performs that content in their sign language.

Built for WP3 "AI-Enhanced Digital Environment" of an EU-funded project serving
Deaf and hard-of-hearing learners in Greece, Italy, Portugal, Poland and the
UK/Ireland.

---

## Read this before deploying

**This plugin contains no sign language content.** It is the machine, not the
dictionary. It will run, and sign nothing, until you load a lexicon.

**It does not translate.** It produces *gloss sequences*: it drops function
words, lemmatises what remains, looks each lemma up in your lexicon and plays
the signs in a heuristically reordered sequence. Sign languages carry grammar in
spatial agreement, facial expression, mouthing and timing — channels this
pipeline cannot express at all.

The [World Federation of the Deaf and WASLI](https://wfdeaf.org/resources/statement-on-use-of-signing-avatars/)
caution against presenting avatar output as equivalent to a human interpreter,
and the [European Union of the Deaf](https://eud.eu/wp-content/uploads/2025/07/Sign-Language-in-the-Era-of-Artificial-Intelligence.pdf)
restates this for AI systems. The plugin is designed around that:

- every translation carries a visible "machine-generated, not reviewed" notice
  that cannot be switched off, only reworded;
- every sign has a review status, and only a Deaf reviewer should set
  "approved";
- every user can report a bad translation, and reports land in a queue;
- the coverage dashboard reports what is *unreviewed*, not just what exists.

Use it as an assistive supplement and a research instrument. Do not present it
as interpretation.

---

## What it does

| | |
|---|---|
| **Triggers** | Click a text block, select text, or sign the whole page. All keyboard accessible. |
| **Lexicon** | One entry per sign per sign language: avatar clip, HamNoSys/SiGML transcription, or both. Managed as a normal post type. |
| **Glosser** | Rule-based, per spoken language (EN, EL, IT, PT, PL). Pure PHP — runs on shared hosting. |
| **Engines** | `clips` (self-hosted video, no third-party requests) or `sigml` (live synthesis via JASigning/CWASA). |
| **Coverage** | Which signs exist, which are reviewed, and which missing words are requested most — the commissioning worklist. |
| **Review** | Per-sign approval workflow plus a user-facing report button. |
| **Integrations** | Polylang, LearnDash, UsersWP, Complianz, Elementor/Hello Elementor. |
| **Privacy** | GDPR export and erase handlers; declares its storage to Complianz. |

Pre-registered sign languages (ISO 639-3): `gss` GSL, `ise` LIS, `psr` LGP,
`pso` PJM, `bfi` BSL, `ase` ASL, `ils` International Sign. Add more with the
`slt_sign_languages` filter.

---

## Install

1. Upload to `/wp-content/plugins/ai-sign-language-tool/` and activate.
2. **Sign Language → Settings** — enable only the sign languages you have
   content for. An enabled language with an empty lexicon shows a player that
   signs nothing.
3. **Sign Language → Import / Export** — download the CSV template, fill it,
   import with *Dry run* ticked first.
4. **Sign Language → Coverage** — watch what is still missing.

Requires WordPress 6.0+ and PHP 7.4+. No external service, no GPU, no build
step.

---

## Lexicon CSV format

| Column | Meaning |
|---|---|
| `gloss` | **Required.** The sign's label, e.g. `SCHOOL`. Unique per sign language. |
| `sl` | ISO 639-3 sign language code. Falls back to the import default. |
| `lemmas` | Comma-separated spoken-language words that map to this sign. Include inflected forms. `fs:a` marks a fingerspelling letter. |
| `sigml` | HamNoSys/SiGML transcription — a full `<hns_sign>` element or bare HamNoSys tags. |
| `video` | URL of an avatar or signer clip for this one sign. |
| `poster` | Still image URL. |
| `duration` | Milliseconds. `0` uses the clip length. |
| `type` | `lexical`, `fingerspell`, `number`, `punctuation`. |
| `status` | `unverified`, `verified`, `rejected`. |
| `source` | Provenance — corpus, dictionary, or the signer's name. Required for the audit trail. |
| `notes` | Reviewer notes. |

Re-importing a file updates the signs it names rather than duplicating them, so
a corrected export can be round-tripped.

---

## How lookup works

For `szkole` (Polish locative of *szkoła*, "school"):

```
szkole
  → normalise            szkole
  → irregular map        (no match)
  → suffix rules         szkol + a  → szkola
  → accent fold          szkola
  → lexicon: exact index   miss
  → lexicon: folded index  HIT → szkoła → SZKOŁA
```

Both the accented and accent-folded forms of every lemma are indexed, because
Greek shifts its accent as words inflect and Polish alternates `ł`/`l` across
cases. Unresolved words are fingerspelled when a manual alphabet exists, and
recorded in the missing report either way.

Word order is adjusted per sentence: time expressions move to the front,
negation and wh-words to the end. These are common tendencies, not rules, and
hold for no sign language absolutely — override per language with the
`slt_reorder_sentence` filter.

---

## Documentation

- [`docs/sourcing-sign-content.md`](docs/sourcing-sign-content.md) — **start
  here.** Where lexicon content comes from, what it costs, and who must sign off.
- [`docs/architecture.md`](docs/architecture.md) — how the pieces fit, and why
  each was chosen over the alternatives.
- [`docs/accessibility.md`](docs/accessibility.md) — WCAG and EN 301 549
  position, and the accessibility of the player itself.

---

## Extending

```php
// Add a sign language.
add_filter( 'slt_sign_languages', function ( $languages ) {
	$languages['gsg'] = array(
		'code' => 'gsg', 'name' => 'German Sign Language', 'native' => 'Deutsche Gebärdensprache',
		'abbr' => 'DGS', 'source' => 'de', 'locales' => array( 'de', 'de_DE' ), 'direction' => 'ltr',
	);
	return $languages;
} );

// Replace the reordering heuristic for one sign language.
add_filter( 'slt_reorder_sentence', function ( $ordered, $original ) { /* … */ return $ordered; }, 10, 2 );

// Adjust a rule set at runtime.
add_filter( 'slt_glosser_rules', function ( $rules, $language ) { /* … */ return $rules; }, 10, 2 );
```

Shortcode: `[sign_language]Text to sign[/sign_language]`, or
`[sign_language text="…" label="…" sl="gss"]`.

## Licence

GPL-2.0-or-later. Sign language content you load is licensed separately by
whoever created it — record it in the `source` column.
