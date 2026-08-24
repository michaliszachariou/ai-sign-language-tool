<?php
/**
 * Portuguese glossing rules (source language for Portuguese Sign Language, LGP).
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

return array(
	'stopwords' => array(
		'o', 'a', 'os', 'as', 'um', 'uma', 'uns', 'umas', 'do', 'da', 'dos', 'das',
		'no', 'na', 'nos', 'nas', 'ao', 'aos', 'à', 'às', 'pelo', 'pela', 'pelos',
		'pelas', 'de', 'em', 'por', 'para', 'com', 'sem', 'sob', 'sobre', 'entre',
		'e', 'ou', 'mas', 'que', 'se', 'como', 'é', 'sou', 'são', 'era', 'foi',
		'ser', 'está', 'estão', 'estar', 'tem', 'têm', 'ter', 'há',
	),
	'negation'  => array( 'não', 'nao', 'nunca', 'nada', 'ninguém', 'ninguem', 'nenhum', 'nenhuma', 'jamais' ),
	'time'      => array(
		'hoje', 'amanhã', 'amanha', 'ontem', 'agora', 'depois', 'cedo', 'tarde',
		'sempre', 'segunda', 'terça', 'terca', 'quarta', 'quinta', 'sexta',
		'sábado', 'sabado', 'domingo', 'janeiro', 'fevereiro', 'março', 'marco',
		'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro',
		'novembro', 'dezembro', 'manhã', 'manha', 'tarde', 'noite', 'semana',
		'mês', 'mes', 'ano',
	),
	'question'  => array( 'quem', 'que', 'quando', 'onde', 'porquê', 'porque', 'como', 'qual', 'quanto' ),
	'irregular' => array(
		'pessoas'   => 'pessoa',
		'crianças'  => 'criança',
		'homens'    => 'homem',
		'mulheres'  => 'mulher',
		'alunos'    => 'aluno',
		'melhor'    => 'bom',
		'pior'      => 'mau',
	),
	'suffixes'  => array(
		array( 'suffix' => 'ções', 'min' => 6, 'replace' => 'ção' ),
		array( 'suffix' => 'mente', 'min' => 7, 'replace' => '' ),
		array( 'suffix' => 'ando', 'min' => 6, 'replace' => 'ar' ),
		array( 'suffix' => 'endo', 'min' => 6, 'replace' => 'er' ),
		array( 'suffix' => 'indo', 'min' => 6, 'replace' => 'ir' ),
		array( 'suffix' => 'ado', 'min' => 5, 'replace' => 'ar' ),
		array( 'suffix' => 'ido', 'min' => 5, 'replace' => 'ir' ),
		array( 'suffix' => 'ais', 'min' => 5, 'replace' => 'al' ),
		array( 'suffix' => 'es', 'min' => 4, 'replace' => '' ),
		array( 'suffix' => 's', 'min' => 4, 'replace' => '' ),
	),
);
