# Architecture

## Constraints that shaped it

| Constraint | Consequence |
|---|---|
| Shared/managed WordPress hosting (PHP + MySQL only) | No Python, no ML inference, no GPU. Glossing is rule-based PHP; rendering is browser WebGL or plain video. |
| Five sign languages | The engine must be sign-language-neutral; only the lexicon differs per language. |
| No Deaf partners at build time | Content must be pluggable and the review state must be first-class, not an afterthought. |
| EU-funded, Deaf-focused | Provenance disclosure and a correction channel are requirements, not features. |

## Request path

```
visitor clicks a paragraph
   │
   ├─ JS collects the block's visible text (excluded selectors removed)
   │
   ├─ POST /wp-json/slt/v1/translate  { text, sl, post_id, locale }
   │     │
   │     ├─ cache lookup — sha256(normalised text + sl + engine)  ──► hit? return
   │     │
   │     ├─ SLT_Glosser
   │     │     ├─ to_plain      strip markup, block bounds → sentence bounds
   │     │     ├─ sentences     split
   │     │     ├─ tokenize      words / numbers, punctuation peeled
   │     │     ├─ classify      stopword (drop) | time | negation | question | content
   │     │     ├─ candidates    lemma, irregular, suffix-stripped, accent-folded
   │     │     ├─ lookup_many   ONE indexed query for the whole block
   │     │     ├─ fingerspell   unresolved words, if an alphabet exists
   │     │     └─ reorder       time → front, negation/wh → end
   │     │
   │     ├─ SLT_Engine  → clips: [{video, poster, duration}]
   │     │               → sigml: <sigml> document per sentence
   │     │
   │     └─ cache store + record unresolved lemmas
   │
   └─ player performs the sequence, announces each sign to the live region
```

## Why these choices

**Rule-based glossing, not a model.** Neural text-to-gloss needs a trained model
per language pair and a runtime to serve it. Neither fits shared hosting, and no
model exists for EL→GSL, PT→LGP or PL→PJM anyway. Rules are inspectable,
correctable by a linguist without retraining, and degrade predictably.

**Lemmas as repeated postmeta rows, not a serialised blob.** A page translation
resolves 50–200 lemmas. Repeated `_slt_lemma` rows are indexed by
`meta_key`/`meta_value`, so `lookup_many()` resolves all of them in a single
query with an `IN` clause. A serialised field would force a full table scan or
one query per word.

**A parallel accent-folded index.** Greek moves its accent as words inflect
(`σχολείο` / `σχολείου` / `σχολεία`) and Polish alternates `ł`/`l` and `ó`/`o`
across cases. Indexing both the exact and folded form of every lemma lets an
inflected surface form reach its sign without the lexicon listing every variant.
`ORDER BY meta_key` keeps exact matches ahead of folded ones.

**Cache keyed on content hash, not post ID.** Editing a paragraph changes its
hash and produces a fresh entry, so no invalidation hook is needed on save, and
identical boilerplate across many lessons shares one cached result.

**Two engines behind one lexicon.** `clips` needs no third-party origin and
works everywhere; the same entries later accept human signer recordings with no
code change. `sigml` synthesises live from HamNoSys via a JASigning/CWASA
avatar, which is one renderer for all five languages — but it loads code from a
third-party origin and carries upstream licence terms, so it is opt-in and the
loader URL is a setting rather than a bundled dependency.

**Two video elements in the clip player.** Signing that stutters between every
sign is unreadable. One element cannot preload its own successor, so the player
alternates two and buffers `n+1` while `n` plays.

## Data model

**Post type `slt_sign`** — one sign, in one sign language.
Taxonomy `slt_sign_language` (slug = ISO 639-3) gives free admin filtering and
an indexed join. Meta: `_slt_lemmas` (editable), `_slt_lemma` + `_slt_lemma_folded`
(generated index), `_slt_sigml`, `_slt_video_url`, `_slt_poster_url`,
`_slt_duration`, `_slt_type`, `_slt_review_status`, `_slt_source_ref`,
`_slt_notes`.

**`{prefix}slt_cache`** — memoised payloads, pruned on a daily cron.
**`{prefix}slt_missing`** — unresolved lemmas with hit counts. Drives the
commissioning worklist.
**`{prefix}slt_feedback`** — user reports, feeding the review queue.

Signs and feedback survive uninstall; caches and the missing table do not.

## Security

- `/translate` is public but rate limited per hashed client address, and input
  is length-capped. It refuses to attach a `post_id` the caller cannot read.
- SiGML is injected into a renderer, so it is validated on save: scripting and
  embedding elements and event-handler attributes are rejected, and the fragment
  must parse as well-formed XML.
- All queries are prepared; generated placeholder lists carry bound values only.
- The uploaded import CSV is parsed and then deleted, never left in the media
  library.
