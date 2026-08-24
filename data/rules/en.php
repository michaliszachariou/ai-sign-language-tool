<?php
/**
 * English glossing rules.
 *
 * Function words are dropped, time expressions are fronted and negation is
 * moved clause-final. These are broad, well-attested tendencies rather than a
 * grammar: the output is an approximation that a Deaf reviewer must correct.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

return array(
	'stopwords' => array(
		'a', 'an', 'the', 'of', 'to', 'in', 'on', 'at', 'by', 'for', 'with', 'from',
		'as', 'into', 'onto', 'upon', 'about', 'over', 'under', 'is', 'am', 'are',
		'was', 'were', 'be', 'been', 'being', 'do', 'does', 'did', 'has', 'have',
		'had', 'will', 'shall', 'would', 'should', 'and', 'or', 'that', 'this',
		'these', 'those', 'it', 'its', 'there', 'here', 'so', 'than', 'then',
	),
	'negation'  => array( 'not', 'no', 'never', 'none', 'nothing', 'nobody', 'cannot', "can't", "don't", "doesn't", "won't", "didn't" ),
	'time'      => array(
		'today', 'tomorrow', 'yesterday', 'now', 'later', 'soon', 'always', 'never',
		'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday',
		'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august',
		'september', 'october', 'november', 'december', 'morning', 'afternoon',
		'evening', 'night', 'week', 'month', 'year', 'yearly', 'daily', 'weekly',
	),
	'question'  => array( 'who', 'what', 'when', 'where', 'why', 'how', 'which', 'whose' ),
	'irregular' => array(
		'children' => 'child',
		'people'   => 'person',
		'men'      => 'man',
		'women'    => 'woman',
		'feet'     => 'foot',
		'teeth'    => 'tooth',
		'better'   => 'good',
		'best'     => 'good',
		'worse'    => 'bad',
		'worst'    => 'bad',
		'went'     => 'go',
		'gone'     => 'go',
		'saw'      => 'see',
		'seen'     => 'see',
		'made'     => 'make',
		'taught'   => 'teach',
		'learnt'   => 'learn',
		'learned'  => 'learn',
		'said'     => 'say',
		'told'     => 'tell',
	),
	'suffixes'  => array(
		array( 'suffix' => 'ies', 'min' => 5, 'replace' => 'y' ),
		array( 'suffix' => 'ing', 'min' => 6, 'replace' => '' ),
		array( 'suffix' => 'ed', 'min' => 5, 'replace' => '' ),
		array( 'suffix' => 'es', 'min' => 5, 'replace' => '' ),
		array( 'suffix' => 's', 'min' => 4, 'replace' => '' ),
	),
);
