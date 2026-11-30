<?php
/**
 * Bulletin RDC: print the official DRC bulletin for a class or one student
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/Bulletin_RDC/includes/BulletinRDC.fnc.php';
require_once 'modules/Bulletin_RDC/includes/BulletinRDCPrint.fnc.php';

$grade_options = DRCGradeLevelOptions();

$class_options = DRCClassOptions();

$class = isset( $_REQUEST['class'] ) && isset( $class_options[ $_REQUEST['class'] ] ) ?
	$_REQUEST['class'] : (string) key( $class_options );

list( $grade_id, $section ) = DRCParseClass( $class );

$student_id = ! empty( $_REQUEST['student_id_rdc'] ) ? (int) $_REQUEST['student_id_rdc'] : 0;

if ( $_REQUEST['modfunc'] === 'print'
	&& $grade_id )
{
	$branches = DRCGetBranches( $grade_id );

	// All students of the class are needed for the rank.
	$class_students = DRCGetStudents( $grade_id, 0, $section );

	if ( ! $branches || ! $class_students )
	{
		BackPrompt( 'Aucune branche ou aucun élève pour cette classe.' );
	}

	$class_student_ids = array_column( $class_students, 'STUDENT_ID' );

	$points = DRCGetPoints( $class_student_ids );

	$results = DRCComputeResults( $branches, $class_student_ids, $points );

	$conduct = DRCGetConduct( $class_student_ids );

	$section_column = DRCFieldColumn( 'Class Section' );

	$handle = PDFStart();

	echo DRCBulletinCSS();

	foreach ( $class_students as $student )
	{
		if ( $student_id && $student['STUDENT_ID'] != $student_id )
		{
			continue;
		}

		echo DRCBulletinHTML(
			$student,
			// Student class with section: "1ère année primaire A".
			trim( $grade_options[ $grade_id ] . ' ' . ( $section_column ?
				mb_strtoupper( trim( (string) issetVal( $student[ $section_column ], '' ) ) ) : '' ) ),
			$branches,
			issetVal( $points[ $student['STUDENT_ID'] ], [] ),
			$results[ $student['STUDENT_ID'] ],
			issetVal( $conduct[ $student['STUDENT_ID'] ], [] ),
			count( $class_students )
		);
	}

	PDFStop( $handle );
}

if ( ! $_REQUEST['modfunc'] )
{
	DrawHeader( ProgramTitle() );

	if ( ! $grade_options )
	{
		echo ErrorMessage( [ 'Aucune classe (niveau scolaire) n\'est définie pour cette école.' ], 'fatal' );
	}

	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] ) . '" method="GET">';
	echo '<input type="hidden" name="modname" value="' . AttrEscape( $_REQUEST['modname'] ) . '" />';

	DrawHeader(
		'<label>Classe ' . SelectInput( $class, 'class', '', $class_options, false, 'autocomplete="off"', false ) . '</label>' . ' &nbsp; ' .
		Buttons( 'Choisir' )
	);

	echo '</form>';

	$students = DRCGetStudents( $grade_id, 0, $section );

	$student_options = [];

	foreach ( $students as $student )
	{
		$student_options[ $student['STUDENT_ID'] ] = DRCStudentName( $student );
	}

	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] .
		'&modfunc=print&_ROSARIO_PDF=true&class=' . urlencode( $class ) ) . '" method="POST" target="_blank">';

	echo '<br />';

	PopTable( 'header', 'Imprimer les bulletins' );

	echo '<table class="cellpadding-5"><tr><td>' . SelectInput(
		'',
		'student_id_rdc',
		'Élève',
		$student_options,
		'Toute la classe (' . count( $students ) . ' élèves)',
		'',
		false
	) . '</td></tr></table>';

	echo '<p class="size-1">Le rang (place) est calculé parmi tous les élèves de la classe.</p>';

	echo '<div class="center">' . SubmitButton( 'Imprimer' ) . '</div>';

	PopTable( 'footer' );

	echo '</form>';
}
