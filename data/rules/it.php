<?php
/**
 * Italian glossing rules (source language for Italian Sign Language, LIS).
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

return array(
	'stopwords' => array(
		'il', 'lo', 'la', 'i', 'gli', 'le', 'un', 'uno', 'una', 'del', 'dello',
		'della', 'dei', 'degli', 'delle', 'al', 'allo', 'alla', 'ai', 'agli',
		'alle', 'dal', 'dalla', 'dai', 'nel', 'nella', 'nei', 'negli', 'nelle',
		'sul', 'sulla', 'sui', 'di', 'a', 'da', 'in', 'con', 'su', 'per', 'tra',
		'fra', 'e', 'ed', 'o', 'ma', 'che', 'chi', 'come', 'se', 'ci', 'si',
		'è', 'e\'', 'sono', 'sei', 'siamo', 'siete', 'era', 'ero', 'essere',
		'ha', 'ho', 'hai', 'abbiamo', 'avete', 'hanno', 'avere',
	),
	'negation'  => array( 'non', 'no', 'mai', 'nessuno', 'niente', 'nulla', 'né', 'ne\'' ),
	'time'      => array(
		'oggi', 'domani', 'ieri', 'adesso', 'ora', 'dopo', 'presto', 'tardi',
		'sempre', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì',
		'sabato', 'domenica', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio',
		'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre',
		'dicembre', 'mattina', 'pomeriggio', 'sera', 'notte', 'settimana',
		'mese', 'anno',
	),
	'question'  => array( 'chi', 'cosa', 'quando', 'dove', 'perché', 'come', 'quale', 'quanto' ),
	'irregular' => array(
		'uomini'   => 'uomo',
		'donne'    => 'donna',
		'bambini'  => 'bambino',
		'persone'  => 'persona',
		'studenti' => 'studente',
		'migliore' => 'buono',
		'peggiore' => 'cattivo',
	),
	'suffixes'  => array(
		array( 'suffix' => 'zioni', 'min' => 7, 'replace' => 'zione' ),
		array( 'suffix' => 'iamo', 'min' => 6, 'replace' => 'are' ),
		array( 'suffix' => 'ando', 'min' => 6, 'replace' => 'are' ),
		array( 'suffix' => 'endo', 'min' => 6, 'replace' => 'ere' ),
		array( 'suffix' => 'ato', 'min' => 5, 'replace' => 'are' ),
		array( 'suffix' => 'ito', 'min' => 5, 'replace' => 'ire' ),
		array( 'suffix' => 'uto', 'min' => 5, 'replace' => 'ere' ),
		array( 'suffix' => 'i', 'min' => 4, 'replace' => 'o' ),
		array( 'suffix' => 'e', 'min' => 4, 'replace' => 'a' ),
	),
);
