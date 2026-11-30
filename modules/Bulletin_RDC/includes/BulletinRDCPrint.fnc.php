<?php
/**
 * Bulletin RDC: bulletin HTML (printed to PDF)
 *
 * Layout follows the official DRC primary bulletin (form IGE/P.S/004).
 *
 * @package RosarioSIS
 * @subpackage modules
 */

/**
 * Bulletin CSS.
 *
 * @return string Style tag.
 */
function DRCBulletinCSS()
{
	return '<style>
	.drc-bulletin { font-family: "Times New Roman", Times, serif; color: #000; font-size: 11px; page-break-after: always; }
	.drc-bulletin:last-child { page-break-after: auto; }
	.drc-bulletin table { border-collapse: collapse; width: 100%; }
	.drc-head { text-align: center; font-weight: bold; font-size: 15px; line-height: 1.25; margin-bottom: 6px; }
	.drc-box { border: 1px solid #000; }
	.drc-info td { padding: 3px 6px; font-size: 12px; font-weight: bold; vertical-align: top; }
	.drc-info .drc-value { font-weight: normal; border-bottom: 1px dotted #000; }
	.drc-digits { display: inline-block; vertical-align: middle; }
	.drc-digits span { display: inline-block; width: 15px; height: 17px; border: 1px solid #000; margin-left: -1px; text-align: center; line-height: 17px; font-weight: normal; }
	.drc-grid { table-layout: fixed; }
	.drc-grid td, .drc-grid th { border: 1px solid #000; padding: 1px 2px; text-align: center; font-size: 10px; height: 13px; overflow: hidden; }
	.drc-grid th { font-weight: normal; font-size: 8px; font-family: Arial, sans-serif; }
	.drc-grid th.drc-term { font-weight: bold; font-size: 8px; }
	.drc-grid td.drc-branch { text-align: left; white-space: nowrap; font-size: 10px; }
	.drc-grid tr.drc-domain td { font-weight: bold; font-family: Arial, sans-serif; font-size: 9px; background: #f2f2f2; }
	.drc-grid tr.drc-heading td { text-align: left; font-weight: bold; font-family: Arial, sans-serif; font-size: 10px; background: #e6e6e6; }
	.drc-grid tr.drc-subtotal td, .drc-grid tr.drc-general td { font-weight: bold; }
	.drc-grid tr.drc-general td { font-size: 11px; }
	.drc-grid tr.drc-footer td.drc-branch { font-weight: bold; font-size: 8px; font-family: Arial, sans-serif; }
	.drc-grid td.drc-hatch { background: #888; background: repeating-linear-gradient(90deg, #000 0, #000 2px, #fff 2px, #fff 4px); background: -webkit-repeating-linear-gradient(0deg, #000 0, #000 2px, #fff 2px, #fff 4px); -webkit-print-color-adjust: exact; print-color-adjust: exact; }
	.drc-grid td.drc-obt { background: #fafafa; }
	.drc-bottom { margin-top: 8px; font-size: 11px; }
	.drc-bottom td { vertical-align: top; padding: 2px 6px; }
	.drc-struck { text-decoration: line-through; }
	.drc-note { font-size: 9px; margin-top: 10px; }
	</style>';
}

/**
 * Digits in boxes (N° ID, Code, N° perm).
 *
 * @param string $value Value.
 * @param int    $boxes Minimum number of boxes.
 *
 * @return string HTML.
 */
function DRCDigitBoxes( $value, $boxes )
{
	$chars = preg_split( '//u', (string) $value, -1, PREG_SPLIT_NO_EMPTY );

	$html = '<span class="drc-digits">';

	for ( $i = 0; $i < max( $boxes, count( $chars ) ); $i++ )
	{
		$html .= '<span>' . ( isset( $chars[ $i ] ) ? htmlspecialchars( $chars[ $i ], ENT_QUOTES ) : '&nbsp;' ) . '</span>';
	}

	return $html . '</span>';
}

/**
 * Table cells for one row of the grid.
 *
 * @param float|null $max_period Sum of maximum per period (null for footer rows).
 * @param array      $values     [ column key ] = cell text (P1, EX1, T1, Y).
 * @param bool       $max_cells  Show maximum values (true) or hatching (false).
 *
 * @return string HTML cells, after the branch cell.
 */
function DRCGridCells( $max_period, $values, $max_cells = true )
{
	$max_cell = function( $slot ) use ( $max_period, $max_cells )
	{
		if ( ! $max_cells )
		{
			return '<td class="drc-hatch"></td>';
		}

		return '<td>' . DRCFormatNumber( DRCSlotMax( $max_period, $slot ) ) . '</td>';
	};

	$value_cell = function( $key, $class = '' ) use ( $values )
	{
		return '<td' . ( $class ? ' class="' . $class . '"' : '' ) . '>' . issetVal( $values[ $key ], '' ) . '</td>';
	};

	$html = '';

	foreach ( DRCStructure()['terms'] as $term )
	{
		if ( $term['num'] === 1 )
		{
			$html .= $max_cells ?
				'<td>' . DRCFormatNumber( $max_period ) . '</td>' :
				'<td class="drc-hatch"></td>';
		}

		foreach ( $term['periods'] as $period )
		{
			$html .= $value_cell( $period );
		}

		$html .= $max_cell( $term['exam'] );
		$html .= $value_cell( $term['exam'], 'drc-obt' );
		$html .= $max_cell( 'T' . $term['num'] );
		$html .= $value_cell( 'T' . $term['num'], 'drc-obt' );
	}

	$html .= $max_cell( 'Y' );
	$html .= $value_cell( 'Y', 'drc-obt' );

	return $html;
}

/**
 * Points cells text for a set of branches.
 *
 * @param array $branches       Branches.
 * @param array $student_points [ branch_id ][ slot ] = points.
 *
 * @return array [ column key ] = formatted points.
 */
function DRCBranchesValues( $branches, $student_points )
{
	$values = [];

	foreach ( DRCScoreColumns() as $column )
	{
		$total = null;

		foreach ( $branches as $branch )
		{
			$value = DRCColumnPoints( issetVal( $student_points[ $branch['ID'] ], [] ), $column['key'] );

			if ( $value !== null )
			{
				$total = (float) $total + $value;
			}
		}

		$values[ $column['key'] ] = DRCFormatNumber( $total );
	}

	return $values;
}

/**
 * One student bulletin.
 *
 * @param array  $student        Student row (with custom fields).
 * @param string $class_title    Class (grade level) title.
 * @param array  $branches       Branches of the class.
 * @param array  $student_points [ branch_id ][ slot ] = points.
 * @param array  $results        DRCComputeResults() for this student.
 * @param array  $conduct        [ slot ] = [ APPLICATION, CONDUITE ].
 * @param int    $class_count    Number of students in the class.
 *
 * @return string HTML.
 */
function DRCBulletinHTML( $student, $class_title, $branches, $student_points, $results, $conduct, $class_count )
{
	$structure = DRCStructure();

	$field = function( $config_item, $default = '' ) use ( $student )
	{
		$column = DRCConfig( $config_item, $default );

		if ( ! $column && $config_item !== 'FIELD_ID_NUMBER' )
		{
			// Default: fields created by the Import élèves module.
			$column = DRCFieldColumn( $config_item === 'FIELD_BIRTHPLACE' ? 'Place of Birth' : 'Permanent Number' );
		}

		return ( $column && isset( $student[ $column ] ) ) ? $student[ $column ] : '';
	};

	$gender = (string) issetVal( $student['CUSTOM_200000000'], '' );

	$sex = $gender !== '' ? mb_strtoupper( mb_substr( $gender, 0, 1 ) ) : '';

	if ( $sex === 'H' )
	{
		$sex = 'M';
	}

	$birthdate = (string) issetVal( $student['CUSTOM_200000004'], '' );

	$birthdate_text = $birthdate ? date( 'd / m / Y', strtotime( $birthdate ) ) : '..... / ..... / ........';

	$syear = UserSyear();

	$school_title = DBGetOne( "SELECT TITLE FROM schools
		WHERE ID='" . UserSchool() . "'
		AND SYEAR='" . $syear . "'" );

	$e = function( $text )
	{
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	};

	$html = '<div class="drc-bulletin">';

	// Header.
	$html .= '<div class="drc-box"><div class="drc-head">REPUBLIQUE DEMOCRATIQUE DU CONGO<br />' .
		$e( DRCConfig( 'MINISTRY_LINE_1', 'MINISTERE DE L\'EDUCATION NATIONALE' ) ) . '<br />' .
		$e( DRCConfig( 'MINISTRY_LINE_2', 'ET NOUVELLE CITOYENNETE' ) ) . '</div>';

	$html .= '<table class="drc-info" style="border-top:1px solid #000"><tr><td colspan="2" style="font-size:14px">N° ID. ' .
		DRCDigitBoxes( $field( 'FIELD_ID_NUMBER', 'CUSTOM_200000003' ), 26 ) . '</td></tr></table>';

	$html .= '<table class="drc-info" style="border-top:1px solid #000"><tr>
		<td style="width:52%;border-right:1px solid #000">
			<table>
			<tr><td>PROVINCE EDUCATIONNELLE :</td><td class="drc-value">' . $e( DRCConfig( 'PROVINCE' ) ) . '</td></tr>
			<tr><td>VILLE :</td><td class="drc-value">' . $e( DRCConfig( 'VILLE' ) ) . '</td></tr>
			<tr><td>COMMUNE / TER. :</td><td class="drc-value">' . $e( DRCConfig( 'COMMUNE' ) ) . '</td></tr>
			<tr><td>ECOLE :</td><td class="drc-value">' . $e( $school_title ) . '</td></tr>
			<tr><td>CODE :</td><td>' . DRCDigitBoxes( DRCConfig( 'SCHOOL_CODE' ), 9 ) . '</td></tr>
			</table>
		</td>
		<td>
			<table>
			<tr><td>ELEVE :</td><td class="drc-value">' . $e( DRCStudentName( $student ) ) . '</td>
				<td>SEXE :</td><td class="drc-value">' . $e( $sex ) . '</td></tr>
			<tr><td>NE(E) A :</td><td class="drc-value">' . $e( $field( 'FIELD_BIRTHPLACE' ) ) . '</td>
				<td>LE :</td><td class="drc-value">' . $birthdate_text . '</td></tr>
			<tr><td>CLASSE :</td><td class="drc-value" colspan="3">' . $e( $class_title ) . '</td></tr>
			<tr><td>N° PERM. :</td><td colspan="3">' . DRCDigitBoxes( $field( 'FIELD_PERM_NUMBER' ), 13 ) . '</td></tr>
			</table>
		</td></tr></table>';

	$html .= '<table class="drc-info" style="border-top:1px solid #000"><tr>
		<td style="font-size:13px">' . $e( DRCConfig( 'BULLETIN_TITLE', 'BULLETIN DE L\'ELEVE DEGRE ELEMENTAIRE (1ère, 2e ANNEE)' ) ) . '</td>
		<td style="font-size:13px;text-align:right">ANNEE SCOLAIRE ' . $syear . ' - ' . ( $syear + 1 ) . '</td>
		</tr></table>';

	// Grid header.
	$k = $structure['periods_per_term'];

	$columns_count = 2 + count( $structure['terms'] ) * ( $k + 4 ) + 2;

	$html .= '<table class="drc-grid"><colgroup><col style="width:16%" />';

	for ( $i = 1; $i < $columns_count; $i++ )
	{
		$html .= '<col />';
	}

	$html .= '</colgroup><thead><tr><th rowspan="2" class="drc-term" style="font-size:11px;letter-spacing:3px">BRANCHES</th>';

	foreach ( $structure['terms'] as $term )
	{
		$html .= '<th class="drc-term" colspan="' . ( $k + 4 + ( $term['num'] === 1 ? 1 : 0 ) ) . '">' .
			$term['title'] . '</th>';
	}

	$html .= '<th class="drc-term" colspan="2">TOTAL</th></tr><tr>';

	$term_short = $structure['term_label'] === 'SEMESTRE' ? 'SEM.' : 'TRIM.';

	foreach ( $structure['terms'] as $term )
	{
		if ( $term['num'] === 1 )
		{
			$html .= '<th>MAX per</th>';
		}

		foreach ( $term['periods'] as $period )
		{
			$html .= '<th>' . DRCSlotLabel( $period, true ) . '</th>';
		}

		$html .= '<th>MAX. EX.</th><th>PTS OBT.</th><th>MAX. ' . $term_short . '</th><th>PTS OBT.</th>';
	}

	$html .= '<th>MAX.</th><th>PTS OBT.</th></tr></thead><tbody>';

	// Group sizes for sub-totals.
	$group_sizes = [];

	foreach ( $branches as $branch )
	{
		$group = (string) $branch['SUBTOTAL_GROUP'];

		$group_sizes[ $group ] = issetVal( $group_sizes[ $group ], 0 ) + 1;
	}

	$current_domain = $current_heading = null;

	$group_branches = [];

	$branches = array_values( $branches );

	foreach ( $branches as $i => $branch )
	{
		if ( $branch['DOMAIN'] !== $current_domain )
		{
			$current_domain = $branch['DOMAIN'];

			$current_heading = null;

			if ( $current_domain )
			{
				$html .= '<tr class="drc-domain"><td colspan="' . $columns_count . '">' . $e( $current_domain ) . '</td></tr>';
			}
		}

		if ( $branch['HEADING'] !== $current_heading )
		{
			$current_heading = $branch['HEADING'];

			if ( $current_heading )
			{
				$html .= '<tr class="drc-heading"><td colspan="' . $columns_count . '">' . $e( $current_heading ) . '</td></tr>';
			}
		}

		$html .= '<tr><td class="drc-branch">' . $e( $branch['TITLE'] ) . '</td>' .
			DRCGridCells( $branch['MAX_PERIOD'], DRCBranchesValues( [ $branch ], $student_points ) ) . '</tr>';

		$group = (string) $branch['SUBTOTAL_GROUP'];

		$group_branches[ $group ][] = $branch;

		$next_group = isset( $branches[ $i + 1 ] ) ? (string) $branches[ $i + 1 ]['SUBTOTAL_GROUP'] : null;

		if ( $group !== '' && $group_sizes[ $group ] > 1 && $next_group !== $group )
		{
			$group_max = array_sum( array_column( $group_branches[ $group ], 'MAX_PERIOD' ) );

			$html .= '<tr class="drc-subtotal"><td class="drc-branch">Sous-total</td>' .
				DRCGridCells( $group_max, DRCBranchesValues( $group_branches[ $group ], $student_points ) ) . '</tr>';
		}
	}

	// Maxima généraux + student totals.
	$total_max = array_sum( array_column( $branches, 'MAX_PERIOD' ) );

	$totals = [];
	$percents = [];
	$ranks = [];
	$counts = [];
	$applications = [];
	$conduites = [];

	$appreciations = DRCAppreciationOptions();

	foreach ( $results as $key => $result )
	{
		$totals[ $key ] = DRCFormatNumber( $result['points'] );

		$percents[ $key ] = $result['percent'] !== null ? DRCFormatNumber( $result['percent'] ) . '%' : '';

		$ranks[ $key ] = $result['rank'] !== null ? $result['rank'] : '';

		$counts[ $key ] = $result['points'] !== null ? $class_count : '';

		if ( $key[0] === 'P' )
		{
			$applications[ $key ] = issetVal( $conduct[ $key ]['APPLICATION'], '' );
			$conduites[ $key ] = issetVal( $conduct[ $key ]['CONDUITE'], '' );
		}
	}

	$html .= '<tr class="drc-general"><td class="drc-branch">Maxima généraux</td>' .
		DRCGridCells( $total_max, $totals ) . '</tr>';

	$footer_rows = [
		'POURCENTAGE' => $percents,
		'PLACE' => $ranks,
		'NBRE D\'ELEVES' => $counts,
		'APPLICATION' => $applications,
		'CONDUITE' => $conduites,
		'SIGNAT. DE L\'INST.' => [],
		'SIGNAT. DU RESP.' => [],
	];

	foreach ( $footer_rows as $label => $values )
	{
		$html .= '<tr class="drc-footer"><td class="drc-branch">' . $e( $label ) . '</td>' .
			DRCGridCells( null, $values, false ) . '</tr>';
	}

	$html .= '</tbody></table>';

	// Decision: strike the mention that does not apply once the final exam has points.
	$last_term = end( $structure['terms'] );

	$decided = isset( $results[ $last_term['exam'] ]['points'] ) && $results[ $last_term['exam'] ]['points'] !== null;

	$passes = $decided && $results['Y']['percent'] >= (float) DRCConfig( 'PASS_PERCENT', '50' );

	$html .= '<table class="drc-bottom"><tr>
		<td style="width:55%">
			<div class="' . ( $decided && ! $passes ? 'drc-struck' : '' ) . '">- L\'élève passe dans la classe supérieure (1)</div>
			<div class="' . ( $decided && $passes ? 'drc-struck' : '' ) . '">- L\'élève double la classe (1)</div>
		</td>
		<td>Fait à ' . ( DRCConfig( 'VILLE' ) ? $e( DRCConfig( 'VILLE' ) ) : '.................................' ) .
			', le ........ / ........ / ............</td>
		</tr></table>';

	$html .= '<table class="drc-bottom" style="margin-top:14px"><tr>
		<td style="width:33%;font-weight:bold">Signature de l\'élève</td>
		<td style="width:33%;font-weight:bold;text-align:center">Sceau de l\'École</td>
		<td style="font-weight:bold;text-align:center">Chef d\'Établissement<br /><br /><br />Noms &amp; Signature</td>
		</tr></table>';

	$html .= '<div class="drc-note">(1) Biffer la mention inutile.<br />
		NOTE IMPORTANTE : Le bulletin est sans valeur s\'il est raturé ou surchargé.
		<div style="text-align:center;font-style:italic;font-weight:bold">Interdiction formelle de reproduire ce bulletin sous peine des sanctions prévues par la loi.</div></div>';

	$html .= '</div></div>';

	return $html;
}
