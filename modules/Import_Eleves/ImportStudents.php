<?php
/**
 * Import students from Excel (.xlsx) or CSV
 *
 * 1. Download the template.
 * 2. Upload the file: every line is checked and shown before anything is saved.
 * 3. Confirm: valid lines are imported (student, enrollment, parent contact, address).
 *
 * @package RosarioSIS
 * @subpackage modules
 */

require_once 'modules/Import_Eleves/includes/ImportEleves.fnc.php';

if ( $_REQUEST['modfunc'] === 'template' )
{
	$columns = ImportElevesColumns();

	$rows = [
		array_map( function( $column )
		{
			return '<b>' . $column[0] . ( $column[1] ? ' *' : '' ) . '</b>';
		}, array_values( $columns ) ),
		array_values( array_column( $columns, 2 ) ),
	];

	$classes = [ [ '<b>Classes valides (colonne « Classe »)</b>' ] ];

	foreach ( DBGet( "SELECT TITLE,SHORT_NAME FROM school_gradelevels
		WHERE SCHOOL_ID='" . UserSchool() . "'
		ORDER BY SORT_ORDER IS NULL,SORT_ORDER,TITLE" ) as $grade )
	{
		$classes[] = [ $grade['TITLE'] ];
	}

	$xlsx = Shuchkin\SimpleXLSXGen::fromArray( $rows, 'Élèves' );

	$xlsx->addSheet( $classes, 'Classes' );

	$xlsx->downloadAs( 'modele-import-eleves.xlsx' );

	exit();
}

DrawHeader( ProgramTitle() );

if ( $_REQUEST['modfunc'] === 'upload'
	&& AllowEdit() )
{
	unset( $_SESSION['ImportEleves'] );

	$file = issetVal( $_FILES['import_file'] );

	$extension = $file ? mb_strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) : '';

	if ( ! $file
		|| $file['error'] !== UPLOAD_ERR_OK
		|| ! is_uploaded_file( $file['tmp_name'] ) )
	{
		$error[] = 'Aucun fichier reçu. Choisissez un fichier .xlsx ou .csv.';
	}
	elseif ( ! in_array( $extension, [ 'xlsx', 'csv' ] ) )
	{
		$error[] = 'Format non pris en charge : .' . $extension . '. Enregistrez le fichier au format Excel (.xlsx) ou CSV.';
	}
	elseif ( $file['size'] > 5 * 1024 * 1024 )
	{
		$error[] = 'Fichier trop volumineux (5 Mo maximum).';
	}
	else
	{
		$rows = $extension === 'xlsx' ?
			ImportElevesReadXLSX( $file['tmp_name'] ) :
			ImportElevesReadCSV( $file['tmp_name'] );

		if ( ! $rows )
		{
			$error[] = 'Impossible de lire le fichier. Vérifiez qu\'il s\'agit bien du modèle Excel.';
		}
		else
		{
			$validated = ImportElevesValidate( $rows );

			if ( $validated['missing_columns'] )
			{
				$error[] = 'Colonnes obligatoires absentes : ' . implode( ', ', $validated['missing_columns'] ) .
					'. Utilisez le modèle et gardez la première ligne (titres).';
			}
			elseif ( ! $validated['rows'] )
			{
				$error[] = 'Le fichier ne contient aucun élève.';
			}
			else
			{
				$_SESSION['ImportEleves'] = [
					'rows' => $validated['rows'],
					'file' => $file['name'],
					'school' => UserSchool(),
					'syear' => UserSyear(),
				];
			}
		}
	}

	$_REQUEST['modfunc'] = ! empty( $_SESSION['ImportEleves'] ) ? 'preview' : false;
}

if ( $_REQUEST['modfunc'] === 'import'
	&& AllowEdit() )
{
	$import = issetVal( $_SESSION['ImportEleves'] );

	unset( $_SESSION['ImportEleves'] );

	if ( ! $import
		|| $import['school'] != UserSchool()
		|| $import['syear'] != UserSyear() )
	{
		$error[] = 'Aucun import en attente. Téléversez le fichier à nouveau.';
	}
	else
	{
		$imported = 0;

		db_trans_start();

		foreach ( $import['rows'] as $row )
		{
			if ( $row['errors'] )
			{
				continue;
			}

			ImportElevesInsert( $row['data'] );

			$imported++;
		}

		db_trans_commit();

		$note[] = button( 'check' ) . '&nbsp;' . $imported . ' élève(s) importé(s) depuis « ' .
			htmlspecialchars( $import['file'], ENT_QUOTES ) . ' ».';
	}

	$_REQUEST['modfunc'] = false;
}

echo ErrorMessage( isset( $error ) ? $error : [] );
echo ErrorMessage( isset( $note ) ? $note : [], 'note' );

if ( $_REQUEST['modfunc'] === 'preview' )
{
	$import = $_SESSION['ImportEleves'];

	$valid = $invalid = 0;

	foreach ( $import['rows'] as $row )
	{
		$row['errors'] ? $invalid++ : $valid++;
	}

	DrawHeader(
		'<b>' . htmlspecialchars( $import['file'], ENT_QUOTES ) . '</b> : ' .
		$valid . ' ligne(s) prête(s) à importer' .
		( $invalid ? ', <span style="color:#c00">' . $invalid . ' ligne(s) avec erreurs (ignorées)</span>' : '' )
	);

	$list = [];

	$columns_def = ImportElevesColumns();

	foreach ( $import['rows'] as $row )
	{
		$data = $row['data'];

		$status = $row['errors'] ?
			'<span style="color:#c00">' . button( 'x' ) . ' ' . htmlspecialchars( implode( ' ; ', $row['errors'] ), ENT_QUOTES ) . '</span>' :
			button( 'check' ) . ' OK';

		if ( $row['warnings'] )
		{
			$status .= '<br /><span style="color:#b36b00">' . htmlspecialchars( implode( ' ; ', $row['warnings'] ), ENT_QUOTES ) . '</span>';
		}

		$list[] = [
			'LINE' => $row['line'],
			'STATUS' => $status,
			'NAME' => htmlspecialchars( trim( mb_strtoupper( $data['LAST_NAME'] . ' ' . $data['MIDDLE_NAME'] ) . ' ' . $data['FIRST_NAME'] ), ENT_QUOTES ),
			'SEX' => htmlspecialchars( $data['SEX'], ENT_QUOTES ),
			'BIRTHDATE' => $data['BIRTHDATE'] ? date( 'd/m/Y', strtotime( $data['BIRTHDATE'] ) ) : '',
			'CLASS' => htmlspecialchars( trim( $data['CLASS'] . ' ' . mb_strtoupper( $data['SECTION'] ) ), ENT_QUOTES ),
			'PARENT' => htmlspecialchars( trim( $data['PARENT_NAME'] . ' ' . ( $data['PARENT_RELATION'] ? '(' . $data['PARENT_RELATION'] . ')' : '' ) ), ENT_QUOTES ),
			'PHONE' => htmlspecialchars( $data['PARENT_PHONE'], ENT_QUOTES ),
		];
	}

	// ListOutput expects a 1-indexed array.
	$list = array_combine( range( 1, count( $list ) ), $list );

	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=import' ) . '" method="POST">';

	DrawHeader(
		'<a href="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] ) . '">« Choisir un autre fichier</a>',
		$valid ? SubmitButton( 'Importer ' . $valid . ' élève(s)' ) : ''
	);

	ListOutput(
		$list,
		[
			'LINE' => 'Ligne',
			'STATUS' => 'Statut',
			'NAME' => 'Élève',
			'SEX' => 'Sexe',
			'BIRTHDATE' => 'Naissance',
			'CLASS' => 'Classe',
			'PARENT' => 'Parent / tuteur',
			'PHONE' => 'WhatsApp',
		],
		'Ligne',
		'Lignes',
		[],
		[],
		[ 'save' => false, 'search' => false, 'sort' => false ]
	);

	if ( $valid )
	{
		echo '<div class="center">' . SubmitButton( 'Importer ' . $valid . ' élève(s)' ) . '</div>';
	}

	echo '</form>';
}

if ( ! $_REQUEST['modfunc'] )
{
	echo '<br />';

	PopTable( 'header', 'Importer des élèves depuis Excel' );

	echo '<ol>
		<li><a href="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=template&_ROSARIO_PDF=true' ) . '" target="_blank">' .
			'<b>Télécharger le modèle Excel</b></a> (une ligne par élève ; colonnes avec * obligatoires).</li>
		<li>Remplissez-le, puis téléversez-le ci-dessous (.xlsx ou .csv).</li>
		<li>Vérifiez l\'aperçu : rien n\'est enregistré avant votre confirmation.</li>
	</ol>';

	echo '<form action="' . URLEscape( 'Modules.php?modname=' . $_REQUEST['modname'] . '&modfunc=upload' ) . '" method="POST" enctype="multipart/form-data">';

	echo '<p><input type="file" name="import_file" accept=".xlsx,.csv" required /></p>';

	echo '<p class="size-1">La colonne « Classe » doit correspondre au nom d\'un niveau scolaire de l\'école
		(École &gt; Niveaux scolaires). Les élèves déjà enregistrés (mêmes noms et date de naissance) sont signalés et ignorés.
		Le téléphone du parent est enregistré comme contact « WhatsApp ».</p>';

	echo '<div class="center">' . SubmitButton( 'Vérifier le fichier' ) . '</div></form>';

	PopTable( 'footer' );
}
