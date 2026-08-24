# Sourcing sign language content

The plugin ships empty. This document is about filling it, which is the real
work and the real cost. Read it before promising a delivery date.

## The situation

Five sign languages are in scope — GSL, LIS, LGP, PJM and BSL/ASL — and no Deaf
partner organisation is secured yet. That ordering has to be reversed. **Find
the partners first.** A lexicon assembled without Deaf involvement will be
wrong in ways a hearing team cannot detect, and presenting it at review as a
sign language deliverable is a worse outcome than presenting a smaller, correct
one.

## Step 1 — Partner before you build content

For each target country, approach the national Deaf association:

| Country | Sign language | Body to approach |
|---|---|---|
| Greece | GSL (`gss`) | Hellenic Federation of the Deaf (OMKE) |
| Italy | LIS (`ise`) | Ente Nazionale Sordi (ENS) |
| Portugal | LGP (`psr`) | Federação Portuguesa das Associações de Surdos (FPAS) |
| Poland | PJM (`pso`) | Polski Związek Głuchych (PZG) |
| — | all of the above | [European Union of the Deaf](https://eud.eu/) can route you to members |

What to ask for, in order of value:

1. A named Deaf reviewer per language who can approve or reject signs. This is
   the minimum viable arrangement — without it, nothing can be marked
   `verified`.
2. Access to an existing lexicon or corpus you may reuse, and on what terms.
3. Signers available to record the vocabulary you are missing.

## Step 2 — Existing resources worth asking for

Do not start from zero. These already exist and are the natural first call:

- **[EASIER](https://www.project-easier.eu/)** (H2020, €4M, 2021–2023, led by
  Athena Research Center) built avatar and translation resources covering
  **Greek and Italian Sign Language** among others. Same EU funding family as
  your project — a partner-to-partner request is the single highest-value
  action on this list.
- **Athena Research Center** (Greece) holds GSL corpora including POLYTROPON,
  and has published HamNoSys-annotated material.
- **Corpus-based Dictionary of Polish Sign Language**, Sign Linguistics
  Laboratory, University of Warsaw — built from 150 Deaf signers, the reference
  resource for **PJM**.
- **University of Hamburg (IDGS)** maintains HamNoSys itself and its
  documentation; the notation is sign-language-neutral and their transcription
  conventions are what your transcribers should follow.
- **[SignAvatars](https://github.com/ZhengdiYu/SignAvatars)** (ECCV 2024) — a
  large 3D sign motion dataset with HamNoSys annotation; research licence,
  check terms before any deployment use.
- **[spoken-to-signed-translation](https://github.com/sign-language-processing/spoken-to-signed-translation)**
  (MIT) — the open pipeline behind sign.mt. Covers DE/CH/BSL, not your four
  target languages, and needs Python, so it cannot run on SiteGround. Useful as
  a reference implementation and for offline pre-generation of clips.

Commercial services ([Signapse](https://www.signapse.ai/),
[Signly](https://www.signly.co/), Hand Talk) cover ASL, BSL and Libras only.
None serves GSL, LIS, LGP or PJM, so none of them solves this project.

## Step 3 — Decide the vocabulary before recording anything

Do not attempt general coverage. A general-purpose lexicon for five languages
is a multi-year corpus project, not a work package.

Instead:

1. Deploy with one language enabled and an empty lexicon on a staging site.
2. Let the team browse the real course content with the player on.
3. Read **Sign Language → Coverage → Signs still needed**. It ranks every
   unresolved word by how often it was actually requested.
4. Commission the top of that list.

A few hundred well-chosen signs covering navigation, course structure and the
recurring domain vocabulary will carry far more of the platform than several
thousand chosen from a dictionary. The missing-word report exists precisely to
make this measurable and reportable.

Prioritise in this order:

1. **Interface and navigation** — menu items, button labels, "next lesson",
   "your progress". Small, closed set, used on every page.
2. **Manual alphabet** — 24–35 letters per language. Unlocks fingerspelling for
   every proper noun and every uncovered word, so it has by far the best
   coverage-per-sign ratio. Enter each letter as a sign whose lemma is
   `fs:a`, `fs:β`, `fs:ł` and so on.
3. **Numbers** 0–20, then tens.
4. **Course domain vocabulary**, from the missing report.

## Step 4 — Recording conventions

If you commission recordings, specify these up front. Retrofitting them is
expensive.

- One sign per clip, **starting and ending in a neutral rest position**, so
  clips concatenate without a visual jolt.
- Consistent framing, distance, lighting and background across the whole set —
  ideally one signer per language for the whole lexicon.
- Head and both hands in frame at all times; signing space is roughly square,
  which is why the player stage is 1:1.
- Plain, non-distracting clothing that contrasts with the background and with
  skin tone.
- H.264 MP4, ~720p, no audio track. Trim tightly.
- Record the signer's name and consent in the `source` column.

Face and hands are the linguistic signal, not decoration: a clip that crops
either is unusable regardless of quality.

## Step 5 — Review workflow

1. Content is imported with `status = unverified`. The player shows it, with the
   machine-generated notice attached.
2. Give each Deaf reviewer a WordPress account with a role holding the
   capability set in **Settings → Capability to manage signs**.
3. They work through **Sign Lexicon**, setting each sign to `verified` or
   `rejected` and leaving notes.
4. They watch **Review Queue** for problems reported by users.
5. Report `verified / total` per language as your coverage metric. Total signs
   is not a quality measure; reviewed signs is.

## Honest cost estimate

Per sign language, for a usable pilot vocabulary:

| Item | Rough scale |
|---|---|
| Deaf reviewer engagement | ongoing, per language — the non-negotiable line |
| Manual alphabet | 24–35 signs |
| Interface + navigation | 100–200 signs |
| Course domain vocabulary | 300–800 signs, driven by the missing report |
| Recording | studio time plus signer fees, per language |

Five languages means five of everything. If the budget covers one or two
properly, do one or two properly and say so — a reviewed GSL lexicon with a
documented method for extending to the rest is a stronger deliverable than five
unreviewed ones.
