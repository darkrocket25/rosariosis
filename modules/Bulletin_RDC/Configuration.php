<?php
/**
 * Bulletin RDC: configuration (per school and school year)
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/Bulletin_RDC/includes/BulletinRDC.fnc.php';

DrawHeader( ProgramTitle() );

$config_items = [
	'TERMS',
	'PERIODS_PER_TERM',
	'MINISTRY_LINE_1',
	'MINISTRY_LINE_2',
	'BULLETIN_TITLE',
	'PROVINCE',
	'VILLE',
	'COMMUNE',
	'SCHOOL_CODE',
	'FIELD_ID_NUMBER',
	'FIELD_PERM_NUMBER',
	'FIELD_BIRTHPLACE',
	'PASS_PERCENT',
];

if ( $_REQUEST['modfunc'] === 'update'
	&& AllowEdit()
	&& ! empty( $_REQUEST['values'] ) )
{
	foreach ( (array) $_REQUEST['values'] as $item => $value )
	{
		if ( in_array( $item, $config_items, true ) )
		{
			ProgramConfig( 'bulletin_rdc', $item, $value );
		}
	}

	$note[] = button( 'check' ) . '&nbsp;' . _( 'The configuration value has been modified.' );

	RedirectURL( [ 'modfunc', 'values' ] );
}

echo ErrorMessage( isset( $note ) ? $note : [], 'note' );

$field_options = [];

$fields_RET = DBGet( "SELECT ID,TITLE
	FROM custom_fields
	WHERE TYPE IN ('text','numeric','select','autos','exports')
	ORDER BY CATEGORY_ID,SORT_ORDER IS NULL,SORT_ORDER,TITLE" );

foreach ( $fields_RET as $field )
{
	$field_options[ 'CUSTOM_' . $field['ID'] ] = ParseMLField( $field['TITLE'] );
}

echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=update' ) . '" method="POST">';

DrawHeader( '', SubmitButton() );

echo '<br />';

PopTable( 'header', 'Structure de l\'année' );

echo '<table class="cellpadding-5"><tr><td>' . SelectInput(
	DRCConfig( 'TERMS', '3' ),
	'values[TERMS]',
	'Divisions de l\'année',
	[ '3' => '3 trimestres (primaire)', '2' => '2 semestres (secondaire)' ],
	false
) . '</td></tr><tr><td>' . SelectInput(
	DRCConfig( 'PERIODS_PER_TERM', '2' ),
	'values[PERIODS_PER_TERM]',
	'Périodes par trimestre / semestre',
	[ '1' => '1', '2' => '2', '3' => '3' ],
	false
) . '</td></tr><tr><td>' . TextInput(
	DRCConfig( 'PASS_PERCENT', '50' ),
	'values[PASS_PERCENT]',
	'Pourcentage minimum pour passer en classe supérieure',
	'type="number" min="0" max="100" step="0.1"'
) . '</td></tr></table>';

echo '<p class="size-1">Le maximum de l\'examen vaut le total des périodes du trimestre / semestre.
	Exemple : 2 périodes de 10 points donnent un examen sur 20 et un trimestre sur 40.</p>';

PopTable( 'footer' );

echo '<br />';

PopTable( 'header', 'En-tête du bulletin' );

echo '<table class="cellpadding-5"><tr><td>' . TextInput(
	DRCConfig( 'MINISTRY_LINE_1', 'MINISTERE DE L\'EDUCATION NATIONALE' ),
	'values[MINISTRY_LINE_1]',
	'Ministère (ligne 1)',
	'size="50" maxlength="100"'
) . '</td></tr><tr><td>' . TextInput(
	DRCConfig( 'MINISTRY_LINE_2', 'ET NOUVELLE CITOYENNETE' ),
	'values[MINISTRY_LINE_2]',
	'Ministère (ligne 2)',
	'size="50" maxlength="100"'
) . '</td></tr><tr><td>' . TextInput(
	DRCConfig( 'BULLETIN_TITLE', 'BULLETIN DE L\'ELEVE DEGRE ELEMENTAIRE (1ère, 2e ANNEE)' ),
	'values[BULLETIN_TITLE]',
	'Titre du bulletin',
	'size="50" maxlength="150"'
) . '</td></tr><tr><td>' . TextInput(
	DRCConfig( 'PROVINCE' ),
	'values[PROVINCE]',
	'Province éducationnelle',
	'maxlength="100"'
) . '</td></tr><tr><td>' . TextInput(
	DRCConfig( 'VILLE' ),
	'values[VILLE]',
	'Ville',
	'maxlength="100"'
) . '</td></tr><tr><td>' . TextInput(
	DRCConfig( 'COMMUNE' ),
	'values[COMMUNE]',
	'Commune / Territoire',
	'maxlength="100"'
) . '</td></tr><tr><td>' . TextInput(
	DRCConfig( 'SCHOOL_CODE' ),
	'values[SCHOOL_CODE]',
	'Code de l\'école',
	'maxlength="20"'
) . '</td></tr></table>';

PopTable( 'footer' );

echo '<br />';

PopTable( 'header', 'Champs élève utilisés sur le bulletin' );

echo '<table class="cellpadding-5"><tr><td>' . SelectInput(
	DRCConfig( 'FIELD_ID_NUMBER', 'CUSTOM_200000003' ),
	'values[FIELD_ID_NUMBER]',
	'N° ID',
	$field_options
) . '</td></tr><tr><td>' . SelectInput(
	DRCConfig( 'FIELD_PERM_NUMBER', DRCFieldColumn( 'Permanent Number' ) ),
	'values[FIELD_PERM_NUMBER]',
	'N° permanent',
	$field_options
) . '</td></tr><tr><td>' . SelectInput(
	DRCConfig( 'FIELD_BIRTHPLACE', DRCFieldColumn( 'Place of Birth' ) ),
	'values[FIELD_BIRTHPLACE]',
	'Né(e) à (lieu de naissance)',
	$field_options
) . '</td></tr></table>';

echo '<p class="size-1">Créez les champs manquants dans Élèves &gt; Champs élèves, puis choisissez-les ici.</p>';

PopTable( 'footer' );

echo '<br /><div class="center">' . SubmitButton() . '</div></form>';
