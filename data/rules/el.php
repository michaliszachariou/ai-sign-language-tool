<?php
/**
 * Greek glossing rules (source language for Greek Sign Language, GSL).
 *
 * Greek is heavily inflected, so suffix stripping is a coarse stand-in for real
 * lemmatisation. Wherever accuracy matters, add the inflected form directly to
 * the sign's lemma list instead of relying on these rules.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

return array(
	'stopwords' => array(
		'ο', 'η', 'το', 'οι', 'τα', 'του', 'τησ', 'των', 'τον', 'την', 'τουσ', 'τισ',
		'ενασ', 'μια', 'ενα', 'ενοσ', 'μιασ', 'σε', 'στο', 'στη', 'στην', 'στον',
		'στουσ', 'στισ', 'στα', 'με', 'απο', 'για', 'προσ', 'κατα', 'παρα', 'ωσ',
		'ειναι', 'ημουν', 'ησουν', 'ηταν', 'ειμαι', 'εισαι', 'ειμαστε', 'ειστε',
		'θα', 'να', 'και', 'κι', 'η', 'αλλα', 'ομωσ', 'που', 'ποσ', 'οτι', 'αν',
	),
	'negation'  => array( 'δεν', 'μην', 'μη', 'οχι', 'ποτε', 'κανενασ', 'καμια', 'κανενα', 'τιποτα' ),
	'time'      => array(
		'σημερα', 'αυριο', 'χθεσ', 'χτεσ', 'τωρα', 'μετα', 'αργοτερα', 'συντομα',
		'παντα', 'δευτερα', 'τριτη', 'τεταρτη', 'πεμπτη', 'παρασκευη', 'σαββατο',
		'κυριακη', 'ιανουαριοσ', 'φεβρουαριοσ', 'μαρτιοσ', 'απριλιοσ', 'μαιοσ',
		'ιουνιοσ', 'ιουλιοσ', 'αυγουστοσ', 'σεπτεμβριοσ', 'οκτωβριοσ', 'νοεμβριοσ',
		'δεκεμβριοσ', 'πρωι', 'μεσημερι', 'απογευμα', 'βραδυ', 'νυχτα', 'εβδομαδα',
		'μηνασ', 'χρονοσ', 'ετοσ',
	),
	'question'  => array( 'ποιοσ', 'ποια', 'ποιο', 'τι', 'ποτε', 'που', 'γιατι', 'πωσ', 'ποσο', 'ποσα' ),
	'irregular' => array(
		'παιδια'    => 'παιδι',
		'ανθρωποι'  => 'ανθρωποσ',
		'γυναικεσ'  => 'γυναικα',
		'ανδρεσ'    => 'ανδρασ',
		'μαθητεσ'   => 'μαθητησ',
		'καθηγητεσ' => 'καθηγητησ',
	),
	'suffixes'  => array(
		array( 'suffix' => 'ουμε', 'min' => 6, 'replace' => 'ω' ),
		array( 'suffix' => 'ετε', 'min' => 6, 'replace' => 'ω' ),
		array( 'suffix' => 'ουν', 'min' => 6, 'replace' => 'ω' ),
		array( 'suffix' => 'εισ', 'min' => 5, 'replace' => 'ω' ),
		array( 'suffix' => 'ματα', 'min' => 6, 'replace' => 'μα' ),
		array( 'suffix' => 'ιων', 'min' => 6, 'replace' => 'ι' ),
		array( 'suffix' => 'ουσ', 'min' => 5, 'replace' => 'οσ' ),
		array( 'suffix' => 'ων', 'min' => 5, 'replace' => '' ),
		array( 'suffix' => 'εσ', 'min' => 5, 'replace' => 'α' ),
		array( 'suffix' => 'οι', 'min' => 5, 'replace' => 'οσ' ),
		array( 'suffix' => 'α', 'min' => 5, 'replace' => 'ο' ),
	),
);
