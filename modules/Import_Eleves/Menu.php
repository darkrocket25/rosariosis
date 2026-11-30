<?php
/**
 * Import Eleves module menu entries
 * Adds "Importer des élèves (Excel)" to the Students menu, Utilities section.
 *
 * @package RosarioSIS
 * @subpackage modules
 */

if ( empty( $menu['Students'] ) )
{
	// Loaded alone (ProgramTitle()): get the Students menu first.
	require 'modules/Students/Menu.php';
}

$menu['Students']['admin']['Import_Eleves/ImportStudents.php'] = 'Importer des élèves (Excel)';
