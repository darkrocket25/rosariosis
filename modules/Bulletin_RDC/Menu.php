<?php
/**
 * Bulletin RDC module menu entries
 *
 * DRC (RDC) grading: points per period and exam, trimester / semester totals,
 * rank and the official bulletin layout.
 *
 * @package RosarioSIS
 * @subpackage modules
 */

$menu['Bulletin_RDC']['admin'] = [
	'title' => 'Bulletins RDC',
	'default' => 'Bulletin_RDC/GradeEntry.php',
	'Bulletin_RDC/GradeEntry.php' => 'Saisie des points',
	'Bulletin_RDC/Bulletins.php' => 'Imprimer les bulletins',
	1 => _( 'Setup' ),
	'Bulletin_RDC/Branches.php' => 'Branches et maxima',
	'Bulletin_RDC/Configuration.php' => _( 'Configuration' ),
] + issetVal( $menu['Bulletin_RDC']['admin'], [] );

$menu['Bulletin_RDC']['teacher'] = [
	'title' => 'Bulletins RDC',
	'default' => 'Bulletin_RDC/GradeEntry.php',
	'Bulletin_RDC/GradeEntry.php' => 'Saisie des points',
	'Bulletin_RDC/Bulletins.php' => 'Imprimer les bulletins',
] + issetVal( $menu['Bulletin_RDC']['teacher'], [] );
