<?php
/**
 * Bulletin RDC: branches (subjects) and maximum per period
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/Bulletin_RDC/includes/BulletinRDC.fnc.php';

DrawHeader( ProgramTitle() );

if ( $_REQUEST['modfunc'] === 'update'
	&& AllowEdit()
	&& ! empty( $_REQUEST['values'] ) )
{
	foreach ( (array) $_REQUEST['values'] as $id => $columns )
	{
		$columns = array_intersect_key(
			(array) $columns,
			array_flip( [ 'DOMAIN', 'HEADING', 'SUBTOTAL_GROUP', 'TITLE', 'MAX_PERIOD', 'GRADE_LEVELS', 'SORT_ORDER' ] )
		);

		if ( isset( $columns['GRADE_LEVELS'] ) )
		{
			$grade_levels = array_filter( array_map( 'intval', (array) $columns['GRADE_LEVELS'] ) );

			$columns['GRADE_LEVELS'] = $grade_levels ? '||' . implode( '||', $grade_levels ) . '||' : '';
		}

		if ( isset( $columns['MAX_PERIOD'] )
			&& $columns['MAX_PERIOD'] !== ''
			&& ( ! is_numeric( $columns['MAX_PERIOD'] ) || $columns['MAX_PERIOD'] <= 0 ) )
		{
			$error[] = 'Le maximum par période doit être un nombre positif.';

			continue;
		}

		if ( isset( $columns['SORT_ORDER'] )
			&& $columns['SORT_ORDER'] !== ''
			&& ! is_numeric( $columns['SORT_ORDER'] ) )
		{
			$columns['SORT_ORDER'] = '';
		}

		if ( $id !== 'new' )
		{
			DBUpdate(
				'drc_branches',
				$columns,
				[ 'ID' => (int) $id, 'SCHOOL_ID' => UserSchool(), 'SYEAR' => UserSyear() ]
			);
		}
		elseif ( ! empty( $columns['TITLE'] )
			&& ! empty( $columns['MAX_PERIOD'] ) )
		{
			DBInsert(
				'drc_branches',
				[ 'SYEAR' => UserSyear(), 'SCHOOL_ID' => UserSchool() ] + $columns
			);
		}
	}

	RedirectURL( [ 'modfunc', 'values' ] );
}

if ( $_REQUEST['modfunc'] === 'template'
	&& AllowEdit() )
{
	if ( Prompt(
		'Confirmer',
		'Ajouter les branches du bulletin 1ère et 2e année primaire (degré élémentaire) ?',
		'<p>Les branches existantes sont conservées.</p>'
	) )
	{
		$sort_order = (int) DBGetOne( "SELECT COALESCE(MAX(SORT_ORDER),0)
			FROM drc_branches
			WHERE SYEAR='" . UserSyear() . "'
			AND SCHOOL_ID='" . UserSchool() . "'" );

		foreach ( DRCTemplatePrimaryElementary() as $branch )
		{
			DBInsert( 'drc_branches', [
				'SYEAR' => UserSyear(),
				'SCHOOL_ID' => UserSchool(),
				'DOMAIN' => DBEscapeString( $branch[0] ),
				'HEADING' => DBEscapeString( $branch[1] ),
				'SUBTOTAL_GROUP' => DBEscapeString( $branch[2] ),
				'TITLE' => DBEscapeString( $branch[3] ),
				'MAX_PERIOD' => $branch[4],
				'SORT_ORDER' => ++$sort_order,
			] );
		}

		RedirectURL( 'modfunc' );
	}
}

if ( $_REQUEST['modfunc'] === 'remove'
	&& AllowEdit() )
{
	if ( DeletePrompt( 'branche' ) )
	{
		DBQuery( "DELETE FROM drc_branches
			WHERE ID='" . (int) $_REQUEST['id'] . "'
			AND SCHOOL_ID='" . UserSchool() . "'
			AND SYEAR='" . UserSyear() . "'" );

		RedirectURL( [ 'modfunc', 'id' ] );
	}
}

if ( ! $_REQUEST['modfunc'] )
{
	echo ErrorMessage( isset( $error ) ? $error : [] );

	$branches_RET = DBGet( "SELECT ID,DOMAIN,HEADING,SUBTOTAL_GROUP,TITLE,MAX_PERIOD,GRADE_LEVELS,SORT_ORDER
		FROM drc_branches
		WHERE SYEAR='" . UserSyear() . "'
		AND SCHOOL_ID='" . UserSchool() . "'
		ORDER BY SORT_ORDER IS NULL,SORT_ORDER,ID",
		[
			'SORT_ORDER' => '_drcMakeInput',
			'DOMAIN' => '_drcMakeInput',
			'HEADING' => '_drcMakeInput',
			'SUBTOTAL_GROUP' => '_drcMakeInput',
			'TITLE' => '_drcMakeInput',
			'MAX_PERIOD' => '_drcMakeInput',
			'GRADE_LEVELS' => '_drcMakeGradeLevels',
		]
	);

	$columns = [
		'SORT_ORDER' => _( 'Sort Order' ),
		'DOMAIN' => 'Domaine',
		'HEADING' => 'Rubrique',
		'SUBTOTAL_GROUP' => 'Groupe de sous-total',
		'TITLE' => 'Branche',
		'MAX_PERIOD' => 'Max. par période',
		'GRADE_LEVELS' => 'Classes (vide = toutes)',
	];

	$link['add']['html'] = [];

	foreach ( array_keys( $columns ) as $column )
	{
		$link['add']['html'][ $column ] = $column === 'GRADE_LEVELS' ?
			_drcMakeGradeLevels( '', $column ) :
			_drcMakeInput( '', $column );
	}

	$link['remove']['link'] = 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=remove';
	$link['remove']['variables'] = [ 'id' => 'ID' ];

	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=update' ) . '" method="POST">';

	DrawHeader(
		'<a href="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=template' ) . '">' .
			'Charger le modèle : 1ère et 2e année primaire</a>',
		SubmitButton()
	);

	DrawHeader( '<span class="legend-gray">Les branches d\'un même « groupe de sous-total » sont additionnées sur une ligne Sous-total.
		La « rubrique » s\'affiche en titre au-dessus des branches (ex. FRANÇAIS).</span>' );

	ListOutput( $branches_RET, $columns, 'Branche', 'Branches', $link );

	echo '<div class="center">' . SubmitButton() . '</div></form>';
}

/**
 * Text input for branch columns.
 *
 * @param string $value  Value.
 * @param string $column Column.
 *
 * @return string Input HTML.
 */
function _drcMakeInput( $value, $column )
{
	global $THIS_RET;

	$id = ! empty( $THIS_RET['ID'] ) ? $THIS_RET['ID'] : 'new';

	$extra = 'maxlength="100"';

	if ( $column === 'MAX_PERIOD' )
	{
		$extra = 'type="number" min="0.5" step="0.5" style="width:5em"';

		$value = $value !== '' ? DRCFormatNumber( $value ) : '';

		$value = str_replace( ',', '.', $value );
	}
	elseif ( $column === 'SORT_ORDER' )
	{
		$extra = 'type="number" step="any" style="width:4em"';
	}
	elseif ( $column === 'TITLE' && $id !== 'new' )
	{
		$extra .= ' required';
	}

	return TextInput( $value, 'values[' . $id . '][' . $column . ']', '', $extra );
}

/**
 * Grade levels checkboxes.
 *
 * @param string $value  ||1||2|| format.
 * @param string $column Column.
 *
 * @return string Input HTML.
 */
function _drcMakeGradeLevels( $value, $column )
{
	global $THIS_RET;

	$id = ! empty( $THIS_RET['ID'] ) ? $THIS_RET['ID'] : 'new';

	return MultipleCheckboxInput(
		$value,
		'values[' . $id . '][' . $column . '][]',
		'',
		DRCGradeLevelOptions()
	);
}
