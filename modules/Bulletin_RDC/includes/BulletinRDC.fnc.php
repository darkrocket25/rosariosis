<?php
/**
 * Bulletin RDC functions
 *
 * Grading model (DRC primary bulletin, form IGE/P.S/004):
 * - The year has N terms (3 trimesters in primary, 2 semesters in secondary).
 * - Each term has K periods (P1, P2...) and one exam (EX1...).
 * - Each branch (subject) has a maximum per period.
 *   Exam maximum = K x period maximum. Term maximum = 2 x K x period maximum.
 *
 * @package RosarioSIS
 * @subpackage modules
 */

/**
 * Module configuration value, with default.
 *
 * @param string $item    Config item.
 * @param string $default Default value.
 *
 * @return string Value.
 */
function DRCConfig( $item, $default = '' )
{
	$value = ProgramConfig( 'bulletin_rdc', $item );

	return ( $value === '' || $value === null ) ? $default : $value;
}

/**
 * Student custom field column by English title, e.g. 'Place of Birth' => 'CUSTOM_200000012'.
 *
 * @param string $title English title (before |).
 *
 * @return string Column or ''.
 */
function DRCFieldColumn( $title )
{
	static $columns = [];

	if ( ! isset( $columns[ $title ] ) )
	{
		$id = DBGetOne( "SELECT ID FROM custom_fields
			WHERE TITLE='" . DBEscapeString( $title ) . "'
			OR TITLE LIKE '" . DBEscapeString( $title ) . "|%'
			ORDER BY ID LIMIT 1" );

		$columns[ $title ] = $id ? 'CUSTOM_' . $id : '';
	}

	return $columns[ $title ];
}

/**
 * Year structure: terms, their periods and exam.
 *
 * @return array [ 'terms' => [ [ 'num' => 1, 'title' => 'PREMIER TRIMESTRE', 'periods' => ['P1','P2'], 'exam' => 'EX1' ], ... ],
 *                 'periods_per_term' => K, 'term_label' => 'TRIMESTRE' ]
 */
function DRCStructure()
{
	$terms_count = (int) DRCConfig( 'TERMS', '3' );

	$periods_per_term = (int) DRCConfig( 'PERIODS_PER_TERM', '2' );

	if ( $terms_count < 1 || $terms_count > 4 )
	{
		$terms_count = 3;
	}

	if ( $periods_per_term < 1 || $periods_per_term > 3 )
	{
		$periods_per_term = 2;
	}

	$term_label = $terms_count === 2 ? 'SEMESTRE' : 'TRIMESTRE';

	$ordinals = [ 1 => 'PREMIER', 2 => 'DEUXIEME', 3 => 'TROISIEME', 4 => 'QUATRIEME' ];

	$terms = [];

	$period_num = 1;

	for ( $t = 1; $t <= $terms_count; $t++ )
	{
		$periods = [];

		for ( $p = 1; $p <= $periods_per_term; $p++ )
		{
			$periods[] = 'P' . $period_num++;
		}

		$terms[] = [
			'num' => $t,
			'title' => $ordinals[ $t ] . ' ' . $term_label,
			'periods' => $periods,
			'exam' => 'EX' . $t,
		];
	}

	return [
		'terms' => $terms,
		'periods_per_term' => $periods_per_term,
		'term_label' => $term_label,
	];
}

/**
 * Slot label: "1ère P.", "2e P.", "Examen 1er trim."
 *
 * @param string $slot Slot code (P1, EX1).
 *
 * @return string Label.
 */
function DRCSlotLabel( $slot, $short = false )
{
	$num = (int) mb_substr( $slot, ( mb_substr( $slot, 0, 2 ) === 'EX' ? 2 : 1 ) );

	if ( mb_substr( $slot, 0, 2 ) === 'EX' )
	{
		$structure = DRCStructure();

		$label = $structure['term_label'] === 'SEMESTRE' ? 'semestre' : 'trimestre';

		return 'Examen ' . ( $num === 1 ? '1er' : $num . 'e' ) . ' ' . $label;
	}

	return ( $num === 1 ? '1ère' : $num . 'e' ) . ( $short ? 'P.' : ' période' );
}

/**
 * All valid slots, in order: P1, P2, EX1, P3...
 *
 * @return array Slot code => label.
 */
function DRCSlots()
{
	$slots = [];

	foreach ( DRCStructure()['terms'] as $term )
	{
		foreach ( $term['periods'] as $period )
		{
			$slots[ $period ] = DRCSlotLabel( $period );
		}

		$slots[ $term['exam'] ] = DRCSlotLabel( $term['exam'] );
	}

	return $slots;
}

/**
 * Maximum for a branch in a slot.
 *
 * @param float  $max_period Branch maximum per period.
 * @param string $slot       Slot code (P1, EX1, T1 for term, Y for year).
 *
 * @return float Maximum.
 */
function DRCSlotMax( $max_period, $slot )
{
	$structure = DRCStructure();

	$k = $structure['periods_per_term'];

	if ( $slot === 'Y' )
	{
		return $max_period * 2 * $k * count( $structure['terms'] );
	}

	if ( mb_substr( $slot, 0, 2 ) === 'EX' )
	{
		return $max_period * $k;
	}

	if ( $slot[0] === 'T' )
	{
		return $max_period * 2 * $k;
	}

	return (float) $max_period;
}

/**
 * Branches for a grade level, in bulletin order.
 *
 * @param int $grade_id Grade level ID.
 *
 * @return array Branches (DBGet result, 1-indexed).
 */
function DRCGetBranches( $grade_id )
{
	return DBGet( "SELECT ID,DOMAIN,HEADING,SUBTOTAL_GROUP,TITLE,MAX_PERIOD,GRADE_LEVELS,SORT_ORDER
		FROM drc_branches
		WHERE SYEAR='" . UserSyear() . "'
		AND SCHOOL_ID='" . UserSchool() . "'
		AND (GRADE_LEVELS IS NULL OR GRADE_LEVELS=''
			OR position('||" . (int) $grade_id . "||' IN GRADE_LEVELS)>0)
		ORDER BY SORT_ORDER IS NULL,SORT_ORDER,ID" );
}

/**
 * Students enrolled today in a grade level.
 *
 * @param int $grade_id   Grade level ID.
 * @param int $student_id Limit to one student (optional).
 * @param string|null $section Class section (A, B...): null for all, '' for students without section.
 *
 * @return array Students (DBGet result, 1-indexed).
 */
function DRCGetStudents( $grade_id, $student_id = 0, $section = null )
{
	$section_sql = '';

	$section_column = DRCFieldColumn( 'Class Section' );

	if ( $section !== null && $section_column )
	{
		$section_sql = $section === '' ?
			" AND COALESCE(LENGTH(TRIM(s." . $section_column . ")),0)=0" :
			" AND UPPER(TRIM(s." . $section_column . "))='" . DBEscapeString( $section ) . "'";
	}

	return DBGet( "SELECT s.STUDENT_ID,s.LAST_NAME,s.MIDDLE_NAME,s.FIRST_NAME,s.*
		FROM students s,student_enrollment se
		WHERE se.STUDENT_ID=s.STUDENT_ID
		AND se.SYEAR='" . UserSyear() . "'
		AND se.SCHOOL_ID='" . UserSchool() . "'
		AND se.GRADE_ID='" . (int) $grade_id . "'
		AND se.START_DATE<=CURRENT_DATE
		AND (se.END_DATE IS NULL OR se.END_DATE>=CURRENT_DATE)" .
		( $student_id ? " AND s.STUDENT_ID='" . (int) $student_id . "'" : '' ) . $section_sql . "
		ORDER BY s.LAST_NAME,s.MIDDLE_NAME,s.FIRST_NAME" );
}

/**
 * Student display name, DRC order: NOM POST-NOM Prénom.
 *
 * @param array $student Student row.
 *
 * @return string Name.
 */
function DRCStudentName( $student )
{
	return trim( mb_strtoupper( $student['LAST_NAME'] ) . ' ' .
		mb_strtoupper( (string) $student['MIDDLE_NAME'] ) . ' ' . $student['FIRST_NAME'] );
}

/**
 * Points for students of a grade level.
 *
 * @param array $student_ids Student IDs.
 *
 * @return array [ student_id ][ branch_id ][ slot ] = points
 */
function DRCGetPoints( $student_ids )
{
	$points = [];

	if ( ! $student_ids )
	{
		return $points;
	}

	$rows = DBGet( "SELECT STUDENT_ID,BRANCH_ID,SLOT,POINTS
		FROM drc_grades
		WHERE SYEAR='" . UserSyear() . "'
		AND SCHOOL_ID='" . UserSchool() . "'
		AND STUDENT_ID IN (" . implode( ',', array_map( 'intval', $student_ids ) ) . ")" );

	foreach ( $rows as $row )
	{
		$points[ $row['STUDENT_ID'] ][ $row['BRANCH_ID'] ][ $row['SLOT'] ] = (float) $row['POINTS'];
	}

	return $points;
}

/**
 * Application and conduct for students.
 *
 * @param array $student_ids Student IDs.
 *
 * @return array [ student_id ][ slot ] = [ 'APPLICATION' => '', 'CONDUITE' => '' ]
 */
function DRCGetConduct( $student_ids )
{
	$conduct = [];

	if ( ! $student_ids )
	{
		return $conduct;
	}

	$rows = DBGet( "SELECT STUDENT_ID,SLOT,APPLICATION,CONDUITE
		FROM drc_conduct
		WHERE SYEAR='" . UserSyear() . "'
		AND SCHOOL_ID='" . UserSchool() . "'
		AND STUDENT_ID IN (" . implode( ',', array_map( 'intval', $student_ids ) ) . ")" );

	foreach ( $rows as $row )
	{
		$conduct[ $row['STUDENT_ID'] ][ $row['SLOT'] ] = $row;
	}

	return $conduct;
}

/**
 * Application / conduct options (DRC appreciation scale).
 *
 * @return array Code => label.
 */
function DRCAppreciationOptions()
{
	return [
		'E' => 'Élite',
		'TB' => 'Très bien',
		'B' => 'Bien',
		'AB' => 'Assez bien',
		'M' => 'Médiocre',
		'MA' => 'Mauvais',
	];
}

/**
 * Bulletin score columns, in order.
 * Each column: key (slot code, T1.. term, Y year), label, whether it has a "MAX" column before it.
 *
 * @return array Columns.
 */
function DRCScoreColumns()
{
	$columns = [];

	foreach ( DRCStructure()['terms'] as $term )
	{
		foreach ( $term['periods'] as $period )
		{
			$columns[] = [ 'key' => $period, 'type' => 'period' ];
		}

		$columns[] = [ 'key' => $term['exam'], 'type' => 'exam' ];

		$columns[] = [ 'key' => 'T' . $term['num'], 'type' => 'term' ];
	}

	$columns[] = [ 'key' => 'Y', 'type' => 'year' ];

	return $columns;
}

/**
 * Points obtained by a student in a branch for a column (slot, term or year).
 * Null when no points entered at all.
 *
 * @param array  $branch_points [ slot ] = points.
 * @param string $key           Column key.
 *
 * @return float|null Points.
 */
function DRCColumnPoints( $branch_points, $key )
{
	if ( $key === 'Y' || $key[0] === 'T' )
	{
		$slots = [];

		foreach ( DRCStructure()['terms'] as $term )
		{
			if ( $key === 'Y' || $key === 'T' . $term['num'] )
			{
				$slots = array_merge( $slots, $term['periods'], [ $term['exam'] ] );
			}
		}

		$total = null;

		foreach ( $slots as $slot )
		{
			if ( isset( $branch_points[ $slot ] ) )
			{
				$total = (float) $total + $branch_points[ $slot ];
			}
		}

		return $total;
	}

	return isset( $branch_points[ $key ] ) ? $branch_points[ $key ] : null;
}

/**
 * Compute totals, percentages and rank for a whole grade level.
 *
 * @param array $branches    Branches.
 * @param array $student_ids Student IDs.
 * @param array $points      Points [ student_id ][ branch_id ][ slot ].
 *
 * @return array [ student_id ][ column key ] = [ 'points' => x|null, 'max' => y, 'percent' => z|null, 'rank' => r|null ]
 */
function DRCComputeResults( $branches, $student_ids, $points )
{
	$results = [];

	foreach ( $student_ids as $student_id )
	{
		foreach ( DRCScoreColumns() as $column )
		{
			$key = $column['key'];

			$obtained = null;

			$max = 0;

			foreach ( $branches as $branch )
			{
				$max += DRCSlotMax( $branch['MAX_PERIOD'], $key );

				$branch_points = isset( $points[ $student_id ][ $branch['ID'] ] ) ?
					$points[ $student_id ][ $branch['ID'] ] : [];

				$value = DRCColumnPoints( $branch_points, $key );

				if ( $value !== null )
				{
					$obtained = (float) $obtained + $value;
				}
			}

			$results[ $student_id ][ $key ] = [
				'points' => $obtained,
				'max' => $max,
				'percent' => ( $obtained !== null && $max > 0 ) ? round( $obtained * 100 / $max, 1 ) : null,
				'rank' => null,
			];
		}
	}

	// Rank (competition ranking: 1, 2, 2, 4) per column, among students with points.
	foreach ( DRCScoreColumns() as $column )
	{
		$key = $column['key'];

		$scores = [];

		foreach ( $student_ids as $student_id )
		{
			if ( $results[ $student_id ][ $key ]['points'] !== null )
			{
				$scores[ $student_id ] = $results[ $student_id ][ $key ]['points'];
			}
		}

		arsort( $scores );

		$rank = 0;

		$position = 0;

		$previous = null;

		foreach ( $scores as $student_id => $score )
		{
			$position++;

			if ( $previous === null || abs( $score - $previous ) > 0.001 )
			{
				$rank = $position;
			}

			$results[ $student_id ][ $key ]['rank'] = $rank;

			$previous = $score;
		}
	}

	return $results;
}

/**
 * Format points: 12, 12.5
 *
 * @param float|null $value Value.
 *
 * @return string Formatted.
 */
function DRCFormatNumber( $value )
{
	if ( $value === null || $value === '' )
	{
		return '';
	}

	$value = round( (float) $value, 2 );

	return ( floor( $value ) == $value ) ?
		number_format( $value, 0, ',', ' ' ) :
		rtrim( rtrim( number_format( $value, 2, ',', ' ' ), '0' ), ',' );
}

/**
 * Grade levels for the current school.
 *
 * @return array ID => title.
 */
function DRCGradeLevelOptions()
{
	$options = [];

	$grade_levels = DBGet( "SELECT ID,TITLE
		FROM school_gradelevels
		WHERE SCHOOL_ID='" . UserSchool() . "'
		ORDER BY SORT_ORDER IS NULL,SORT_ORDER,TITLE" );

	foreach ( $grade_levels as $grade_level )
	{
		$options[ $grade_level['ID'] ] = $grade_level['TITLE'];
	}

	return $options;
}

/**
 * Classes: grade levels, split by section (1ère A, 1ère B) when students have one.
 *
 * @return array Key ("grade_id" or "grade_id|A") => title.
 */
function DRCClassOptions()
{
	$options = [];

	$section_column = DRCFieldColumn( 'Class Section' );

	$sections = [];

	if ( $section_column )
	{
		$sections_RET = DBGet( "SELECT DISTINCT se.GRADE_ID,UPPER(TRIM(s." . $section_column . ")) AS SECTION
			FROM students s,student_enrollment se
			WHERE se.STUDENT_ID=s.STUDENT_ID
			AND se.SYEAR='" . UserSyear() . "'
			AND se.SCHOOL_ID='" . UserSchool() . "'
			AND se.START_DATE<=CURRENT_DATE
			AND (se.END_DATE IS NULL OR se.END_DATE>=CURRENT_DATE)
			AND LENGTH(TRIM(s." . $section_column . "))>0
			ORDER BY SECTION" );

		foreach ( $sections_RET as $section )
		{
			$sections[ $section['GRADE_ID'] ][] = $section['SECTION'];
		}

		// Grades with sections where some students have none yet.
		$no_section_RET = DBGet( "SELECT DISTINCT se.GRADE_ID
			FROM students s,student_enrollment se
			WHERE se.STUDENT_ID=s.STUDENT_ID
			AND se.SYEAR='" . UserSyear() . "'
			AND se.SCHOOL_ID='" . UserSchool() . "'
			AND se.START_DATE<=CURRENT_DATE
			AND (se.END_DATE IS NULL OR se.END_DATE>=CURRENT_DATE)
			AND COALESCE(LENGTH(TRIM(s." . $section_column . ")),0)=0" );

		foreach ( $no_section_RET as $no_section )
		{
			if ( ! empty( $sections[ $no_section['GRADE_ID'] ] ) )
			{
				$sections[ $no_section['GRADE_ID'] ][] = '';
			}
		}
	}

	foreach ( DRCGradeLevelOptions() as $grade_id => $title )
	{
		if ( empty( $sections[ $grade_id ] ) )
		{
			$options[ $grade_id ] = $title;

			continue;
		}

		foreach ( $sections[ $grade_id ] as $section )
		{
			$options[ $grade_id . '|' . $section ] = $section === '' ?
				$title . ' (sans section)' :
				$title . ' ' . $section;
		}

		$options[ $grade_id ] = $title . ' (toutes sections)';
	}

	return $options;
}

/**
 * Parse a class key: "3|A" => [ 3, 'A' ], "3" => [ 3, null ].
 *
 * @param string $class Class key.
 *
 * @return array [ grade_id, section|null ].
 */
function DRCParseClass( $class )
{
	$parts = explode( '|', (string) $class, 2 );

	return [ (int) $parts[0], isset( $parts[1] ) ? $parts[1] : null ];
}

/**
 * Bulletin template: DRC primary, 1st and 2nd year (degré élémentaire).
 * Taken from the official form IGE/P.S/004.
 *
 * @return array [ domain, heading, subtotal group, title, max per period ]
 */
function DRCTemplatePrimaryElementary()
{
	$langues = 'DOMAINE DES LANGUES';
	$maths = 'DOMAINE DES MATHEMATIQUES, SCIENCES ET TECHNOLOGIE';
	$social = 'DOMAINE DE L\'UNIVERS SOCIAL ET ENVIRONNEMENT';
	$arts = 'DOMAINE DES ARTS';
	$perso = 'DOMAINE DU DEVELOPPEMENT PERSONNEL';

	return [
		[ $langues, 'LANGUES CONGOLAISES', 'LANGUES CONGOLAISES', 'Expression orale', 20 ],
		[ $langues, 'LANGUES CONGOLAISES', 'LANGUES CONGOLAISES', 'Expression écrite', 20 ],
		[ $langues, 'FRANÇAIS', 'FRANÇAIS', 'Vocabulaire', 10 ],
		[ $langues, 'FRANÇAIS', 'FRANÇAIS', 'Expression orale', 20 ],
		[ $langues, '', 'LECTURE', 'Lect. - Écriture en langues congolaises', 30 ],
		[ $maths, 'MATHEMATIQUES', 'MST', 'Mesures des grandeurs', 10 ],
		[ $maths, 'MATHEMATIQUES', 'MST', 'Formes géométriques', 10 ],
		[ $maths, 'MATHEMATIQUES', 'MST', 'Numération', 20 ],
		[ $maths, 'MATHEMATIQUES', 'MST', 'Opérations', 20 ],
		[ $maths, 'MATHEMATIQUES', 'MST', 'Problèmes', 20 ],
		[ $maths, 'SCIENCES', 'MST', 'Sciences d\'éveil', 20 ],
		[ $maths, 'TECHNOLOGIE', 'MST', 'Technologie', 10 ],
		[ $social, '', 'SOCIAL', 'Éd. Civ. & Morale', 10 ],
		[ $social, '', 'SOCIAL', 'Éd. Santé & Env.', 10 ],
		[ $arts, 'EDUCATION ARTISTIQUE', 'ARTS', 'Arts plastiques', 10 ],
		[ $arts, 'EDUCATION ARTISTIQUE', 'ARTS', 'Arts dramatiques', 10 ],
		[ $perso, '', 'PERSO', 'Éd. phys. & sportive', 10 ],
		[ $perso, '', 'PERSO', 'Init. Trav. Prod.', 10 ],
		[ $perso, '', 'PERSO', 'Religion', 10 ],
	];
}
