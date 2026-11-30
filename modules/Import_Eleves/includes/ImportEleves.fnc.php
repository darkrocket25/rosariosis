<?php
/**
 * Import Eleves functions
 *
 * @package RosarioSIS
 * @subpackage modules
 */

/**
 * Template columns: key => [ header, required, example ].
 *
 * @return array Columns.
 */
function ImportElevesColumns()
{
	return [
		'LAST_NAME' => [ 'Nom', true, 'KABILA' ],
		'MIDDLE_NAME' => [ 'Post-nom', false, 'MUKENDI' ],
		'FIRST_NAME' => [ 'Prénom', true, 'Grâce' ],
		'SEX' => [ 'Sexe (M/F)', false, 'F' ],
		'BIRTHDATE' => [ 'Date de naissance (JJ/MM/AAAA)', false, '12/03/2019' ],
		'BIRTHPLACE' => [ 'Lieu de naissance', false, 'Kinshasa' ],
		'ID_NUMBER' => [ 'N° ID', false, '' ],
		'PERM_NUMBER' => [ 'N° permanent', false, '' ],
		'CLASS' => [ 'Classe', true, '1ère année primaire' ],
		'SECTION' => [ 'Section (A, B...)', false, 'A' ],
		'ENROLL_DATE' => [ 'Date d\'inscription (JJ/MM/AAAA)', false, '' ],
		'PARENT_NAME' => [ 'Nom du parent / tuteur', false, 'MUKENDI Jean' ],
		'PARENT_RELATION' => [ 'Lien (Père, Mère, Tuteur...)', false, 'Père' ],
		'PARENT_PHONE' => [ 'Téléphone WhatsApp du parent', false, '+243 812 345 678' ],
		'ADDRESS' => [ 'Adresse', false, '12, av. Kasa-Vubu, Limete' ],
	];
}

/**
 * Read the first sheet of an .xlsx file into rows of strings.
 * Minimal reader: shared strings, inline strings, numbers, booleans.
 *
 * @param string $path File path.
 *
 * @return array|false Rows (0-indexed arrays of cell values), false on error.
 */
function ImportElevesReadXLSX( $path )
{
	if ( ! class_exists( 'ZipArchive' ) )
	{
		return false;
	}

	$zip = new ZipArchive;

	if ( $zip->open( $path ) !== true )
	{
		return false;
	}

	$shared_strings = [];

	$xml = $zip->getFromName( 'xl/sharedStrings.xml' );

	if ( $xml )
	{
		$sst = @simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );

		if ( $sst )
		{
			foreach ( $sst->si as $si )
			{
				if ( isset( $si->t ) )
				{
					$shared_strings[] = (string) $si->t;

					continue;
				}

				// Rich text: concatenate runs.
				$text = '';

				foreach ( $si->r as $run )
				{
					$text .= (string) $run->t;
				}

				$shared_strings[] = $text;
			}
		}
	}

	// First sheet path from workbook relationships.
	$sheet_path = 'xl/worksheets/sheet1.xml';

	$workbook = @simplexml_load_string( (string) $zip->getFromName( 'xl/workbook.xml' ), 'SimpleXMLElement', LIBXML_NONET );

	$rels = @simplexml_load_string( (string) $zip->getFromName( 'xl/_rels/workbook.xml.rels' ), 'SimpleXMLElement', LIBXML_NONET );

	if ( $workbook && $rels && isset( $workbook->sheets->sheet[0] ) )
	{
		$rid = (string) $workbook->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )->id;

		foreach ( $rels->Relationship as $rel )
		{
			if ( (string) $rel['Id'] === $rid )
			{
				$target = ltrim( (string) $rel['Target'], '/' );

				$sheet_path = strpos( $target, 'xl/' ) === 0 ? $target : 'xl/' . $target;
			}
		}
	}

	$sheet = @simplexml_load_string( (string) $zip->getFromName( $sheet_path ), 'SimpleXMLElement', LIBXML_NONET );

	$zip->close();

	if ( ! $sheet || ! isset( $sheet->sheetData ) )
	{
		return false;
	}

	$rows = [];

	foreach ( $sheet->sheetData->row as $row )
	{
		$values = [];

		foreach ( $row->c as $cell )
		{
			$col = ImportElevesColumnIndex( (string) $cell['r'] );

			$type = (string) $cell['t'];

			if ( $type === 's' )
			{
				$value = issetVal( $shared_strings[ (int) $cell->v ], '' );
			}
			elseif ( $type === 'inlineStr' )
			{
				$value = (string) $cell->is->t;
			}
			else
			{
				$value = (string) $cell->v;
			}

			if ( $col === null )
			{
				$values[] = $value;
			}
			else
			{
				$values[ $col ] = $value;
			}
		}

		if ( $values )
		{
			$max = max( array_keys( $values ) );

			$rows[] = array_replace( array_fill( 0, $max + 1, '' ), $values );
		}
		else
		{
			$rows[] = [];
		}
	}

	return $rows;
}

/**
 * Column index from cell reference: A1 => 0, AB3 => 27.
 *
 * @param string $ref Cell reference.
 *
 * @return int|null Index.
 */
function ImportElevesColumnIndex( $ref )
{
	if ( ! preg_match( '/^([A-Z]+)/', $ref, $m ) )
	{
		return null;
	}

	$index = 0;

	foreach ( str_split( $m[1] ) as $letter )
	{
		$index = $index * 26 + ( ord( $letter ) - 64 );
	}

	return $index - 1;
}

/**
 * Read a CSV file (comma or semicolon, UTF-8 or Windows-1252).
 *
 * @param string $path File path.
 *
 * @return array Rows.
 */
function ImportElevesReadCSV( $path )
{
	$content = file_get_contents( $path );

	// Remove UTF-8 BOM.
	$content = preg_replace( '/^\xEF\xBB\xBF/', '', $content );

	if ( ! mb_check_encoding( $content, 'UTF-8' ) )
	{
		$content = mb_convert_encoding( $content, 'UTF-8', 'Windows-1252' );
	}

	$first_line = strtok( $content, "\n" );

	$delimiter = substr_count( $first_line, ';' ) > substr_count( $first_line, ',' ) ? ';' : ',';

	$rows = [];

	$handle = fopen( 'php://temp', 'r+' );

	fwrite( $handle, $content );

	rewind( $handle );

	while ( ( $row = fgetcsv( $handle, 0, $delimiter, '"', '\\' ) ) !== false )
	{
		$rows[] = $row;
	}

	fclose( $handle );

	return $rows;
}

/**
 * Parse a date: JJ/MM/AAAA, JJ-MM-AAAA, AAAA-MM-JJ or Excel serial number.
 *
 * @param string $value Value.
 *
 * @return string|false|null ISO date, null if empty, false if invalid.
 */
function ImportElevesParseDate( $value )
{
	$value = trim( (string) $value );

	if ( $value === '' )
	{
		return null;
	}

	if ( is_numeric( $value ) && $value > 1000 && $value < 80000 )
	{
		// Excel serial date (1900 system).
		return gmdate( 'Y-m-d', (int) round( ( $value - 25569 ) * 86400 ) );
	}

	if ( preg_match( '#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $value, $m )
		&& checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) )
	{
		return sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
	}

	if ( preg_match( '#^(\d{4})-(\d{1,2})-(\d{1,2})#', $value, $m )
		&& checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) )
	{
		return sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
	}

	return false;
}

/**
 * Normalize a DRC phone number to +243XXXXXXXXX when possible.
 *
 * @param string $value Phone.
 *
 * @return string|false Normalized phone, '' if empty, false if invalid.
 */
function ImportElevesNormalizePhone( $value )
{
	$digits = preg_replace( '/[^\d+]/', '', (string) $value );

	if ( $digits === '' )
	{
		return '';
	}

	if ( strpos( $digits, '00' ) === 0 )
	{
		$digits = '+' . substr( $digits, 2 );
	}

	// Local DRC format: 0812345678 => +243812345678.
	if ( preg_match( '/^0(\d{9})$/', $digits, $m ) )
	{
		$digits = '+243' . $m[1];
	}

	// 812345678 => +243812345678.
	if ( preg_match( '/^(\d{9})$/', $digits, $m ) )
	{
		$digits = '+243' . $m[1];
	}

	if ( preg_match( '/^243\d{9}$/', $digits ) )
	{
		$digits = '+' . $digits;
	}

	if ( ! preg_match( '/^\+\d{8,15}$/', $digits ) )
	{
		return false;
	}

	return $digits;
}

/**
 * Normalize text for matching: lowercase, no accents, single spaces.
 *
 * @param string $value Value.
 *
 * @return string Normalized.
 */
function ImportElevesNormalize( $value )
{
	$value = mb_strtolower( trim( (string) $value ) );

	if ( class_exists( 'Normalizer' ) )
	{
		$value = preg_replace( '/\p{Mn}/u', '', Normalizer::normalize( $value, Normalizer::FORM_D ) );
	}

	return preg_replace( '/\s+/', ' ', $value );
}

/**
 * Student custom field column by English title, e.g. 'Place of Birth' => 'CUSTOM_200000012'.
 *
 * @param string $title English title (before |).
 *
 * @return string Column or ''.
 */
function ImportElevesFieldColumn( $title )
{
	$id = DBGetOne( "SELECT ID FROM custom_fields
		WHERE TITLE='" . DBEscapeString( $title ) . "'
		OR TITLE LIKE '" . DBEscapeString( $title ) . "|%'
		ORDER BY ID LIMIT 1" );

	return $id ? 'CUSTOM_' . $id : '';
}

/**
 * Validate rows from the file.
 *
 * @param array $rows File rows; first row is the header.
 *
 * @return array [ 'rows' => [ [ 'line' => n, 'data' => [...], 'errors' => [], 'warnings' => [] ] ], 'missing_columns' => [] ]
 */
function ImportElevesValidate( $rows )
{
	$columns = ImportElevesColumns();

	$header = array_map( function( $text )
	{
		// Remove the "*" required marker.
		return ImportElevesNormalize( trim( str_replace( '*', '', (string) $text ) ) );
	}, (array) array_shift( $rows ) );

	// Map file columns to keys by header text; accept the start of the header (e.g. "Sexe").
	$map = [];

	foreach ( $columns as $key => $column )
	{
		$wanted = ImportElevesNormalize( $column[0] );

		$short = ImportElevesNormalize( preg_replace( '/\s*\(.*$/', '', $column[0] ) );

		foreach ( $header as $index => $text )
		{
			if ( $text === $wanted || $text === $short )
			{
				$map[ $key ] = $index;

				break;
			}
		}
	}

	$missing_columns = [];

	foreach ( $columns as $key => $column )
	{
		if ( $column[1] && ! isset( $map[ $key ] ) )
		{
			$missing_columns[] = $column[0];
		}
	}

	if ( $missing_columns )
	{
		return [ 'rows' => [], 'missing_columns' => $missing_columns ];
	}

	// Classes of the school: match title or short name.
	$classes = [];

	foreach ( DBGet( "SELECT ID,TITLE,SHORT_NAME FROM school_gradelevels
		WHERE SCHOOL_ID='" . UserSchool() . "'" ) as $grade )
	{
		$classes[ ImportElevesNormalize( $grade['TITLE'] ) ] = $grade['ID'];

		if ( $grade['SHORT_NAME'] !== '' )
		{
			$classes[ ImportElevesNormalize( $grade['SHORT_NAME'] ) ] = $grade['ID'];
		}
	}

	$results = [];

	$seen = [];

	foreach ( $rows as $i => $row )
	{
		$data = [];

		foreach ( $columns as $key => $column )
		{
			$data[ $key ] = isset( $map[ $key ] ) ? trim( (string) issetVal( $row[ $map[ $key ] ], '' ) ) : '';
		}

		// Skip empty lines.
		if ( implode( '', $data ) === '' )
		{
			continue;
		}

		$errors = $warnings = [];

		foreach ( [ 'LAST_NAME', 'FIRST_NAME', 'CLASS' ] as $key )
		{
			if ( $data[ $key ] === '' )
			{
				$errors[] = $columns[ $key ][0] . ' manquant';
			}
		}

		foreach ( [ 'LAST_NAME' => 50, 'MIDDLE_NAME' => 50, 'FIRST_NAME' => 50 ] as $key => $max_length )
		{
			if ( mb_strlen( $data[ $key ] ) > $max_length )
			{
				$errors[] = $columns[ $key ][0] . ' trop long (' . $max_length . ' caractères max.)';
			}
		}

		$data['GRADE_ID'] = '';

		if ( $data['CLASS'] !== '' )
		{
			$class_key = ImportElevesNormalize( $data['CLASS'] );

			if ( isset( $classes[ $class_key ] ) )
			{
				$data['GRADE_ID'] = $classes[ $class_key ];
			}
			else
			{
				$errors[] = 'Classe inconnue : « ' . $data['CLASS'] . ' »';
			}
		}

		if ( mb_strlen( $data['SECTION'] ) > 10 )
		{
			$errors[] = 'Section trop longue : « ' . $data['SECTION'] . ' » (ex. A, B)';
		}

		$sex = mb_strtoupper( mb_substr( $data['SEX'], 0, 1 ) );

		if ( $data['SEX'] !== '' && ! in_array( $sex, [ 'M', 'F', 'H' ] ) )
		{
			$errors[] = 'Sexe invalide : « ' . $data['SEX'] . ' » (M ou F)';
		}

		$data['SEX'] = $sex === 'H' ? 'M' : $sex;

		foreach ( [ 'BIRTHDATE', 'ENROLL_DATE' ] as $key )
		{
			$date = ImportElevesParseDate( $data[ $key ] );

			if ( $date === false )
			{
				$errors[] = $columns[ $key ][0] . ' invalide : « ' . $data[ $key ] . ' »';
			}

			$data[ $key ] = $date ? $date : '';
		}

		if ( $data['PARENT_PHONE'] !== '' )
		{
			$phone = ImportElevesNormalizePhone( $data['PARENT_PHONE'] );

			if ( $phone === false )
			{
				$warnings[] = 'Téléphone non reconnu, enregistré tel quel : « ' . $data['PARENT_PHONE'] . ' »';
			}
			else
			{
				$data['PARENT_PHONE'] = $phone;
			}
		}

		if ( $data['PARENT_PHONE'] !== '' && $data['PARENT_NAME'] === '' )
		{
			$warnings[] = 'Téléphone sans nom de parent : le contact sera nommé « Parent ».';
		}

		// Duplicates: same names and birthdate already in the file or in the database.
		$identity = ImportElevesNormalize( $data['LAST_NAME'] . '|' . $data['MIDDLE_NAME'] . '|' . $data['FIRST_NAME'] . '|' . $data['BIRTHDATE'] );

		if ( isset( $seen[ $identity ] ) )
		{
			$errors[] = 'Doublon de la ligne ' . $seen[ $identity ];
		}
		else
		{
			$seen[ $identity ] = $i + 2;
		}

		if ( ! $errors )
		{
			$existing = DBGetOne( "SELECT STUDENT_ID FROM students
				WHERE LOWER(LAST_NAME)=LOWER('" . DBEscapeString( $data['LAST_NAME'] ) . "')
				AND LOWER(FIRST_NAME)=LOWER('" . DBEscapeString( $data['FIRST_NAME'] ) . "')
				AND LOWER(COALESCE(MIDDLE_NAME,''))=LOWER('" . DBEscapeString( $data['MIDDLE_NAME'] ) . "')" .
				( $data['BIRTHDATE'] ? " AND CUSTOM_200000004='" . $data['BIRTHDATE'] . "'" : '' ) . "
				LIMIT 1" );

			if ( $existing )
			{
				$errors[] = 'Élève déjà enregistré (ID ' . $existing . ')';
			}
		}

		$results[] = [
			'line' => $i + 2,
			'data' => $data,
			'errors' => $errors,
			'warnings' => $warnings,
		];
	}

	return [ 'rows' => $results, 'missing_columns' => [] ];
}

/**
 * Import one valid row: student, enrollment, parent contact and address.
 *
 * @param array $data Row data (validated).
 *
 * @return int Student ID.
 */
function ImportElevesInsert( $data )
{
	static $fields = null,
		$gender_options = null,
		$calendar_id = null,
		$enrollment_code = null;

	if ( $fields === null )
	{
		$fields = [
			'BIRTHPLACE' => ImportElevesFieldColumn( 'Place of Birth' ),
			'PERM_NUMBER' => ImportElevesFieldColumn( 'Permanent Number' ),
			'SECTION' => ImportElevesFieldColumn( 'Class Section' ),
		];

		$gender_options = explode( "\n", str_replace( "\r", '', (string) DBGetOne( "SELECT SELECT_OPTIONS
			FROM custom_fields WHERE ID=200000000" ) ) );

		$calendar_id = DBGetOne( "SELECT CALENDAR_ID FROM attendance_calendars
			WHERE SCHOOL_ID='" . UserSchool() . "'
			AND SYEAR='" . UserSyear() . "'
			ORDER BY DEFAULT_CALENDAR IS NULL,DEFAULT_CALENDAR DESC,CALENDAR_ID
			LIMIT 1" );

		$enrollment_code = DBGetOne( "SELECT ID FROM student_enrollment_codes
			WHERE SYEAR='" . UserSyear() . "'
			AND TYPE='Add'
			ORDER BY DEFAULT_CODE IS NULL,DEFAULT_CODE DESC,SORT_ORDER,ID
			LIMIT 1" );
	}

	$e = function( $value )
	{
		return DBEscapeString( (string) $value );
	};

	$student = [
		'LAST_NAME' => $e( $data['LAST_NAME'] ),
		'MIDDLE_NAME' => $e( $data['MIDDLE_NAME'] ),
		'FIRST_NAME' => $e( $data['FIRST_NAME'] ),
		'CUSTOM_200000003' => $e( $data['ID_NUMBER'] ),
		'CUSTOM_200000004' => $data['BIRTHDATE'],
	];

	if ( $data['SEX'] )
	{
		// Gender select options: first is male, second is female (Male/Female, Masculin/Féminin).
		$index = $data['SEX'] === 'F' ? 1 : 0;

		$student['CUSTOM_200000000'] = $e( issetVal( $gender_options[ $index ], $data['SEX'] ) );
	}

	if ( $fields['BIRTHPLACE'] )
	{
		$student[ $fields['BIRTHPLACE'] ] = $e( $data['BIRTHPLACE'] );
	}

	if ( $fields['SECTION'] && $data['SECTION'] !== '' )
	{
		$student[ $fields['SECTION'] ] = $e( mb_strtoupper( $data['SECTION'] ) );
	}

	if ( $fields['PERM_NUMBER'] )
	{
		$student[ $fields['PERM_NUMBER'] ] = $e( $data['PERM_NUMBER'] );
	}

	$student_id = DBInsert( 'students', $student, 'id' );

	DBInsert( 'student_enrollment', [
		'SYEAR' => UserSyear(),
		'SCHOOL_ID' => UserSchool(),
		'STUDENT_ID' => (int) $student_id,
		'GRADE_ID' => (int) $data['GRADE_ID'],
		'START_DATE' => $data['ENROLL_DATE'] ? $data['ENROLL_DATE'] : DBDate(),
		'ENROLLMENT_CODE' => $enrollment_code,
		'CALENDAR_ID' => $calendar_id,
	] );

	$address_id = 0;

	if ( $data['ADDRESS'] !== '' )
	{
		$address_id = DBInsert( 'address', [
			'ADDRESS' => $e( $data['ADDRESS'] ),
			'PHONE' => $e( mb_substr( $data['PARENT_PHONE'], 0, 30 ) ),
		], 'id' );

		DBInsert( 'students_join_address', [
			'STUDENT_ID' => (int) $student_id,
			'ADDRESS_ID' => (int) $address_id,
			'RESIDENCE' => 'Y',
			'MAILING' => 'Y',
		] );
	}

	if ( $data['PARENT_NAME'] !== '' || $data['PARENT_PHONE'] !== '' )
	{
		// "MUKENDI Jean": last word is the first name when there are two words or more.
		$parts = preg_split( '/\s+/', $data['PARENT_NAME'] !== '' ? $data['PARENT_NAME'] : 'Parent' );

		$first_name = count( $parts ) > 1 ? array_pop( $parts ) : '-';

		$last_name = implode( ' ', $parts );

		$person_id = DBInsert( 'people', [
			'LAST_NAME' => $e( mb_substr( $last_name, 0, 50 ) ),
			'FIRST_NAME' => $e( mb_substr( $first_name, 0, 50 ) ),
		], 'id' );

		DBInsert( 'students_join_people', [
			'STUDENT_ID' => (int) $student_id,
			'PERSON_ID' => (int) $person_id,
			'ADDRESS_ID' => (int) $address_id,
			'CUSTODY' => 'Y',
			'EMERGENCY' => 'Y',
			'STUDENT_RELATION' => $e( mb_substr( $data['PARENT_RELATION'], 0, 100 ) ),
		] );

		if ( $data['PARENT_PHONE'] !== '' )
		{
			DBInsert( 'people_join_contacts', [
				'PERSON_ID' => (int) $person_id,
				'TITLE' => 'WhatsApp',
				'VALUE' => $e( mb_substr( $data['PARENT_PHONE'], 0, 100 ) ),
			] );
		}
	}

	return (int) $student_id;
}
