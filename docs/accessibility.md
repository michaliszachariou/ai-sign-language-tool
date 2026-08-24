# Accessibility position

## Where this sits in the standards

WCAG's sign language criterion, [1.2.6 Sign Language
(Prerecorded)](https://www.w3.org/WAI/WCAG21/Understanding/sign-language-prerecorded.html),
is **Level AAA**, and it applies to prerecorded audio in synchronised media.
EN 301 549 — the European standard behind the Web Accessibility Directive —
requires **Level AA**.

Two things follow.

**One:** signing static page text is *above* the legal baseline. It is not
required of you. Frame it that way in reporting — it is a genuine
accessibility contribution, not a compliance patch.

**Two:** it does not substitute for AA. Captions (1.2.2), audio description
(1.2.5 at AA level 1.2.3), contrast, keyboard access and the rest still have to
be met independently. This plugin does not move you toward AA at all. If any
part of the platform carries video or audio, captions remain the obligation.

Note also that 1.2.6 concerns *synchronised media*. Signing body text, which is
what this plugin does, is outside its scope entirely — it addresses a real need
(many Deaf people are far more fluent in their sign language than in written
Greek, Italian, Portuguese or Polish) that WCAG simply does not legislate.

## Accessibility of the player itself

The tool must not itself introduce barriers.

- **Signable blocks** are given `role="button"`, `tabindex="0"` and a
  descriptive `aria-label`, and respond to Enter and Space — so the click-to-sign
  affordance is equally available from the keyboard. Clicks on real links and
  controls inside a block are never hijacked.
- **The panel** is a labelled `role="dialog"` with `aria-modal="false"`, so it
  does not trap focus away from the page it is describing. Escape closes it and
  returns focus to the launcher.
- **Playback progress** is announced through a `role="status"` live region,
  naming each sign and its position in the sequence.
- **Targets** are at least 44×44 CSS pixels (WCAG 2.5.8); the launcher is 48px.
- **Contrast** meets 1.4.3 at 4.5:1 or better in both the light and dark
  palettes, which follow `prefers-color-scheme`.
- **Focus** is visible on every control with a 3px outline at 2px offset.
- **No autoplay** of anything until the visitor asks for it.
- **Gloss and source text** are shown alongside the avatar by default, so the
  output is checkable by someone who reads the written language.

## Coexisting with your existing accessibility toolbar

The generic accessibility plugin and this one both place a floating control.
Set **Settings → Position** so the two do not overlap, and check at 320px
viewport width where both collapse to icons. If your toolbar offers font
scaling, verify that signable blocks still meet the target size at the largest
setting.

## What it does not solve

- It does not make video content accessible. Caption your videos.
- It does not replace an interpreter for live or interactive content.
- It does not produce sign language. It produces a gloss sequence, which is a
  reading aid — see the note in the main README.
