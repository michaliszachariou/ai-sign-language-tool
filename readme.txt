=== AI Sign Language Tool ===
Contributors: wp3aide
Tags: accessibility, sign language, deaf, learndash, a11y
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Click-to-sign accessibility layer: renders page and LearnDash course content as sign language through an avatar.

== Description ==

Adds a sign language player to a WordPress site. A visitor clicks any paragraph,
heading or list item — or selects text, or presses one button to sign the whole
page — and an avatar performs the content in their sign language.

Built for a multilingual e-learning platform serving Deaf and hard-of-hearing
learners across several countries, so it handles one sign language per site
language rather than assuming a single one.

**What it does**

* Click-to-sign on any text block, on a text selection, or on the whole page.
* A managed sign lexicon: one entry per sign per sign language, holding an
  avatar clip, a HamNoSys/SiGML transcription, or both.
* A rule-based glosser per spoken language that drops function words,
  lemmatises what is left and applies sign-language word order tendencies.
* Two rendering engines: self-hosted avatar clips, or live synthesis through a
  JASigning/CWASA avatar.
* Coverage reporting: which signs exist, which are reviewed, and — most useful
  of all — which missing words are being requested most often.
* A review workflow so a Deaf signer can approve or reject each sign, and a
  report button so users can flag bad output.
* Polylang, LearnDash, UsersWP and Complianz integration.
* GDPR export and erase handlers for the small amount of data it stores.

**What it does not do**

This plugin ships **no sign language content**. It is the machine, not the
dictionary. Signs must be sourced from Deaf-led organisations, national sign
language corpora, or recordings commissioned from Deaf signers, and validated
by Deaf reviewers before use.

Nor does it translate. It produces gloss sequences — an ordered list of signs —
which is a useful approximation, not sign language. The World Federation of the
Deaf and the World Association of Sign Language Interpreters both caution
against presenting avatar output as equivalent to a human interpreter. Every
translation this plugin renders carries a visible notice saying so.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` and activate it.
2. Go to **Sign Language → Settings** and switch on the sign languages you have
   lexicon content for.
3. Import a lexicon under **Sign Language → Import / Export**.
4. Check **Sign Language → Coverage** to see what is still missing.

== Frequently Asked Questions ==

= Does it work on shared hosting? =

Yes. Everything runs in PHP and in the browser. There is no Python service, no
GPU and no external API.

= Which sign languages are supported? =

Any, as long as you supply the lexicon. Greek (GSL), Italian (LIS), Portuguese
(LGP), Polish (PJM), British (BSL), American (ASL) and International Sign are
pre-registered with their ISO 639-3 codes; more can be added with a filter.

= Can I use it without an avatar at all? =

Yes. The clip engine plays whatever video a sign entry points at, including
recordings of a human signer. That is the option Deaf organisations prefer.

== Changelog ==

= 1.0.0 =
* Initial release.
