<?php
/**
 * Polish glossing rules (source language for Polish Sign Language, PJM).
 *
 * Polish has seven cases and no articles, so the stopword list is short and the
 * suffix table does most of the work. Expect a lower automatic hit rate here
 * than in the Romance languages; supply inflected forms in the lemma list.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

return array(
	'stopwords' => array(
		'w', 'we', 'z', 'ze', 'na', 'do', 'od', 'po', 'za', 'o', 'u', 'przy',
		'pod', 'nad', 'przez', 'dla', 'bez', 'i', 'a', 'oraz', 'lub', 'albo',
		'ale', 'że', 'ze', 'aby', 'żeby', 'jeśli', 'jesli', 'jak', 'się', 'sie',
		'jest', 'są', 'sa', 'być', 'byc', 'był', 'byl', 'była', 'byla', 'było',
		'byli', 'będzie', 'bedzie', 'to', 'ten', 'ta', 'te', 'tym', 'tego',
	),
	'negation'  => array( 'nie', 'nigdy', 'nic', 'nikt', 'żaden', 'zaden', 'żadna', 'zadna' ),
	'time'      => array(
		'dziś', 'dzis', 'dzisiaj', 'jutro', 'wczoraj', 'teraz', 'potem', 'wkrótce',
		'wkrotce', 'zawsze', 'poniedziałek', 'poniedzialek', 'wtorek', 'środa',
		'sroda', 'czwartek', 'piątek', 'piatek', 'sobota', 'niedziela',
		'styczeń', 'luty', 'marzec', 'kwiecień', 'maj', 'czerwiec', 'lipiec',
		'sierpień', 'wrzesień', 'październik', 'listopad', 'grudzień',
		'rano', 'popołudnie', 'wieczór', 'wieczor', 'noc', 'tydzień', 'tydzien',
		'miesiąc', 'miesiac', 'rok',
	),
	'question'  => array( 'kto', 'co', 'kiedy', 'gdzie', 'dlaczego', 'jak', 'który', 'ktory', 'ile' ),
	'irregular' => array(
		'ludzie'   => 'człowiek',
		'ludzi'    => 'człowiek',
		'dzieci'   => 'dziecko',
		'kobiety'  => 'kobieta',
		'mężczyźni' => 'mężczyzna',
		'lepszy'   => 'dobry',
		'gorszy'   => 'zły',
	),
	'suffixes'  => array(
		array( 'suffix' => 'ami', 'min' => 6, 'replace' => '' ),
		array( 'suffix' => 'ach', 'min' => 6, 'replace' => '' ),
		array( 'suffix' => 'owi', 'min' => 6, 'replace' => '' ),
		array( 'suffix' => 'ów', 'min' => 5, 'replace' => '' ),
		array( 'suffix' => 'em', 'min' => 5, 'replace' => '' ),
		array( 'suffix' => 'ie', 'min' => 5, 'replace' => 'a' ),
		// Locative and plural -e on feminine nouns: szkole -> szkoła, reached
		// through the accent-folded index because of the ł/l alternation.
		array( 'suffix' => 'e', 'min' => 5, 'replace' => 'a' ),
		array( 'suffix' => 'ę', 'min' => 4, 'replace' => 'a' ),
		array( 'suffix' => 'y', 'min' => 4, 'replace' => '' ),
		array( 'suffix' => 'i', 'min' => 4, 'replace' => '' ),
		array( 'suffix' => 'a', 'min' => 4, 'replace' => '' ),
	),
);
