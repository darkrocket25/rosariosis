<?php
/**
 * Bulletin RDC: enter points for one class (grade level) and one period or exam
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/Bulletin_RDC/includes/BulletinRDC.fnc.php';

DrawHeader( ProgramTitle() );

$grade_options = DRCGradeLevelOptions();

$class_options = DRCClassOptions();

$class = isset( $_REQUEST['class'] ) && isset( $class_options[ $_REQUEST['class'] ] ) ?
	$_REQUEST['class'] : (string) key( $class_options );

list( $grade_id, $section ) = DRCParseClass( $class );

$slots = DRCSlots();

$slot = isset( $_REQUEST['slot'] ) && isset( $slots[ $_REQUEST['slot'] ] ) ?
	$_REQUEST['slot'] : (string) key( $slots );

$is_period = $slot && $slot[0] === 'P';

if ( $_REQUEST['modfunc'] === 'save'
	&& AllowEdit()
	&& $grade_id
	&& $slot )
{
	$branches = [];

	foreach ( DRCGetBranches( $grade_id ) as $branch )
	{
		$branches[ $branch['ID'] ] = $branch;
	}

	$students = [];

	foreach ( DRCGetStudents( $grade_id, 0, $section ) as $student )
	{
		$students[ $student['STUDENT_ID'] ] = true;
	}

	$saved = 0;

	foreach ( (array) issetVal( $_REQUEST['points'], [] ) as $student_id => $branch_points )
	{
		if ( empty( $students[ $student_id ] ) )
		{
			continue;
		}

		foreach ( (array) $branch_points as $branch_id => $value )
		{
			if ( empty( $branches[ $branch_id ] ) )
			{
				continue;
			}

			$value = trim( str_replace( ',', '.', $value ) );

			$where_sql = " WHERE STUDENT_ID='" . (int) $student_id . "'
				AND BRANCH_ID='" . (int) $branch_id . "'
				AND SLOT='" . $slot . "'
				AND SYEAR='" . UserSyear() . "'
				AND SCHOOL_ID='" . UserSchool() . "'";

			if ( $value === '' )
			{
				DBQuery( "DELETE FROM drc_grades" . $where_sql );

				continue;
			}

			$max = DRCSlotMax( $branches[ $branch_id ]['MAX_PERIOD'], $slot );

			if ( ! is_numeric( $value ) || $value < 0 || $value > $max )
			{
				$error[ $branch_id ] = sprintf(
					'%s : les points doivent être entre 0 et %s. Valeur refusée : %s',
					$branches[ $branch_id ]['TITLE'],
					DRCFormatNumber( $max ),
					$value
				);

				continue;
			}

			$exists = DBGetOne( "SELECT 1 FROM drc_grades" . $where_sql );

			if ( $exists )
			{
				DBQuery( "UPDATE drc_grades SET POINTS='" . (float) $value . "'" . $where_sql );
			}
			else
			{
				DBInsert( 'drc_grades', [
					'SYEAR' => UserSyear(),
					'SCHOOL_ID' => UserSchool(),
					'STUDENT_ID' => (int) $student_id,
					'BRANCH_ID' => (int) $branch_id,
					'SLOT' => $slot,
					'POINTS' => (float) $value,
				] );
			}

			$saved++;
		}
	}

	if ( $is_period )
	{
		$appreciations = DRCAppreciationOptions();

		foreach ( (array) issetVal( $_REQUEST['conduct'], [] ) as $student_id => $conduct )
		{
			if ( empty( $students[ $student_id ] ) )
			{
				continue;
			}

			$application = isset( $appreciations[ issetVal( $conduct['APPLICATION'] ) ] ) ? $conduct['APPLICATION'] : '';
			$conduite = isset( $appreciations[ issetVal( $conduct['CONDUITE'] ) ] ) ? $conduct['CONDUITE'] : '';

			DBQuery( "DELETE FROM drc_conduct
				WHERE STUDENT_ID='" . (int) $student_id . "'
				AND SLOT='" . $slot . "'
				AND SYEAR='" . UserSyear() . "'
				AND SCHOOL_ID='" . UserSchool() . "'" );

			if ( $application || $conduite )
			{
				DBInsert( 'drc_conduct', [
					'SYEAR' => UserSyear(),
					'SCHOOL_ID' => UserSchool(),
					'STUDENT_ID' => (int) $student_id,
					'SLOT' => $slot,
					'APPLICATION' => $application,
					'CONDUITE' => $conduite,
				] );
			}
		}
	}

	if ( empty( $error ) )
	{
		$note[] = button( 'check' ) . '&nbsp;Points enregistrés.';
	}

	$_REQUEST['modfunc'] = false;
}

echo ErrorMessage( isset( $error ) ? array_values( $error ) : [] );
echo ErrorMessage( isset( $note ) ? $note : [], 'note' );

if ( ! $grade_options )
{
	echo ErrorMessage( [ 'Aucune classe (niveau scolaire) n\'est définie pour cette école.' ], 'fatal' );
}

// Class and period selection.
echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] ) . '" method="GET">';
echo '<input type="hidden" name="modname" value="' . AttrEscape( $_REQUEST['modname'] ) . '" />';

DrawHeader(
	'<label>Classe ' . SelectInput( $class, 'class', '', $class_options, false, 'autocomplete="off"', false ) . '</label>' . ' &nbsp; ' .
	'<label>Période / examen ' . SelectInput( $slot, 'slot', '', $slots, false, 'autocomplete="off"', false ) . '</label>' . ' &nbsp; ' .
	Buttons( 'Afficher' )
);

echo '</form>';

$branches = DRCGetBranches( $grade_id );

if ( ! $branches )
{
	echo ErrorMessage( [ 'Aucune branche pour cette classe. Ajoutez-les dans Bulletins RDC > Branches et maxima.' ], 'warning' );

	return;
}

$students = DRCGetStudents( $grade_id, 0, $section );

if ( ! $students )
{
	echo ErrorMessage( [ 'Aucun élève inscrit dans cette classe.' ], 'warning' );

	return;
}

$student_ids = array_column( $students, 'STUDENT_ID' );

$points = DRCGetPoints( $student_ids );

$conduct = DRCGetConduct( $student_ids );

echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] .
	'&modfunc=save&class=' . urlencode( $class ) . '&slot=' . $slot ) . '" method="POST">';

DrawHeader(
	'<b>' . $class_options[ $class ] . ' — ' . $slots[ $slot ] . '</b> · ' . count( $students ) . ' élèves',
	AllowEdit() ? SubmitButton() : ''
);

echo '<style>
.drc-grid-wrap { overflow-x: auto; max-width: 100%; }
.drc-grid { border-collapse: collapse; }
.drc-grid th, .drc-grid td { border: 1px solid #ccc; padding: 2px 4px; text-align: center; }
.drc-grid th { font-size: smaller; vertical-align: bottom; max-width: 6em; }
.drc-grid td.drc-name, .drc-grid th.drc-name { text-align: left; white-space: nowrap; position: sticky; left: 0; background: #fff; }
.drc-grid input[type=number] { width: 4.2em; }
.drc-grid tr.drc-total td { font-weight: bold; }
</style>';

echo '<div class="drc-grid-wrap"><table class="drc-grid"><thead><tr><th class="drc-name">Élève</th>';

foreach ( $branches as $branch )
{
	echo '<th>' . htmlspecialchars( $branch['TITLE'], ENT_QUOTES ) .
		'<br /><span class="legend-gray">/ ' . DRCFormatNumber( DRCSlotMax( $branch['MAX_PERIOD'], $slot ) ) . '</span></th>';
}

echo '<th>Total<br /><span class="legend-gray">/ ';

$total_max = 0;

foreach ( $branches as $branch )
{
	$total_max += DRCSlotMax( $branch['MAX_PERIOD'], $slot );
}

echo DRCFormatNumber( $total_max ) . '</span></th>';

if ( $is_period )
{
	echo '<th>Application</th><th>Conduite</th>';
}

echo '</tr></thead><tbody>';

$appreciation_options = DRCAppreciationOptions();

foreach ( $students as $student )
{
	$student_id = $student['STUDENT_ID'];

	echo '<tr><td class="drc-name">' . htmlspecialchars( DRCStudentName( $student ), ENT_QUOTES ) . '</td>';

	$total = null;

	foreach ( $branches as $branch )
	{
		$value = isset( $points[ $student_id ][ $branch['ID'] ][ $slot ] ) ?
			$points[ $student_id ][ $branch['ID'] ][ $slot ] : null;

		if ( $value !== null )
		{
			$total = (float) $total + $value;
		}

		$max = DRCSlotMax( $branch['MAX_PERIOD'], $slot );

		if ( AllowEdit() )
		{
			echo '<td><input type="number" min="0" max="' . AttrEscape( $max ) . '" step="0.5" ' .
				'name="' . AttrEscape( 'points[' . $student_id . '][' . $branch['ID'] . ']' ) . '" ' .
				'value="' . AttrEscape( $value === null ? '' : $value + 0 ) . '" ' .
				'aria-label="' . AttrEscape( DRCStudentName( $student ) . ' — ' . $branch['TITLE'] ) . '" /></td>';
		}
		else
		{
			echo '<td>' . DRCFormatNumber( $value ) . '</td>';
		}
	}

	echo '<td><b>' . DRCFormatNumber( $total ) . '</b></td>';

	if ( $is_period )
	{
		foreach ( [ 'APPLICATION', 'CONDUITE' ] as $column )
		{
			$value = isset( $conduct[ $student_id ][ $slot ][ $column ] ) ?
				$conduct[ $student_id ][ $slot ][ $column ] : '';

			echo '<td>' . ( AllowEdit() ?
				SelectInput( $value, 'conduct[' . $student_id . '][' . $column . ']', '', $appreciation_options, 'N/A', '', false ) :
				issetVal( $appreciation_options[ $value ], '' ) ) . '</td>';
		}
	}

	echo '</tr>';
}

echo '</tbody></table></div>';

if ( AllowEdit() )
{
	echo '<br /><div class="center">' . SubmitButton() . '</div>';
}

echo '</form>';
