<?php
/*
 * Copyright (C) 2026 Laurent MAGNIN <laurent.magnin@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file        bankstatement_import.php
 * \ingroup     ezcompta
 * \brief       Dedicated page to test Python PDF parsing and import BankRecord statements
 */

$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
global $conf, $db, $hookmanager, $langs, $user;

require_once DOL_DOCUMENT_ROOT.'/core/lib/bank.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/ezcompta/class/bankrecord.class.php');
dol_include_once('/ezcompta/lib/ezcompta_bankstatement.lib.php');

// Security check
if (!$user->hasRight('banque', 'lire') && !$user->hasRight('banque', 'read')) {
	accessforbidden();
}

$langs->loadLangs(array("banks", "bills", "compta", "ezcompta@ezcompta", "other"));

$action = GETPOST('action', 'aZ09');
$fk_bank = GETPOSTINT('fk_bank');
$can_edit = ($user->hasRight('banque', 'modifier') || $user->hasRight('banque', 'write'));

$reconcilable_accounts = ezcomptaLoadReconcilableAccounts($db);
if (empty($fk_bank) || !isset($reconcilable_accounts[$fk_bank])) {
	$acc_keys = array_keys($reconcilable_accounts);
	$fk_bank = !empty($acc_keys) ? (int) $acc_keys[0] : 0;
}

$temp_folder = DOL_DATA_ROOT.'/banque-temporaire';
if (!is_dir($temp_folder)) {
	$alt_temp = DOL_DOCUMENT_ROOT.'/../documents/banque-temporaire';
	if (is_dir($alt_temp)) {
		$temp_folder = $alt_temp;
	}
}

$preview_dir = $conf->ezcompta->dir_temp.'/import_preview';
$parser_result = null;
$analyzed_file_path = '';
$analyzed_file_name = '';

/**
 * Helper to parse DD/MM/YYYY or ISO date string from parser JSON into timestamp.
 *
 * @param  string   $date_str Raw date string
 * @return int|string         Timestamp or empty string
 */
function ezcomptaParseImportDate($date_str)
{
	$date_str = trim((string) $date_str);
	if ($date_str === '') {
		return '';
	}
	if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date_str, $m)) {
		return dol_mktime(12, 0, 0, (int) $m[2], (int) $m[1], (int) $m[3]);
	}
	if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date_str, $m)) {
		return dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
	}
	return dol_stringtotime($date_str);
}

/*
 * Actions
 */

// 1. Analyze uploaded PDF with Python parser (preview without saving)
if ($action == 'analyze_pdf') {
	if (!empty($_FILES['statement_pdf']['tmp_name']) && is_uploaded_file($_FILES['statement_pdf']['tmp_name'])) {
		$orig_name = basename((string) $_FILES['statement_pdf']['name']);
		$ext = strtolower((string) pathinfo($orig_name, PATHINFO_EXTENSION));
		if ($ext !== 'pdf') {
			setEventMessages($langs->trans("ErrorPdfRequired"), null, 'errors');
		} else {
			if (!is_dir($preview_dir)) {
				dol_mkdir($preview_dir);
			}
			$clean_name = dol_sanitizeFileName($orig_name);
			$staged_path = $preview_dir.'/u'.((int) $user->id).'_'.time().'_'.$clean_name;
			if (dol_move_uploaded_file($_FILES['statement_pdf']['tmp_name'], $staged_path, 1) > 0) {
				$analyzed_file_path = $staged_path;
				$analyzed_file_name = $clean_name;
				$parser_result = ezcomptaRunPdfParser($staged_path);
				if (!$parser_result['ok']) {
					setEventMessages($langs->trans("ErrorPythonParserFailed").': '.$parser_result['error'], null, 'errors');
				}
			} else {
				setEventMessages($langs->trans("ErrorFailToCopyFile", $_FILES['statement_pdf']['tmp_name'], $staged_path), null, 'errors');
			}
		}
	} else {
		setEventMessages($langs->trans("ErrorPdfRequired"), null, 'errors');
	}
}

// 2. Analyze an existing PDF inside documents/banque-temporaire
if ($action == 'analyze_temp') {
	$temp_name = basename(GETPOST('temp_file', 'alpha'));
	$candidate = $temp_folder.'/'.$temp_name;
	if ($temp_name !== '' && is_file($candidate) && strtolower((string) pathinfo($candidate, PATHINFO_EXTENSION)) === 'pdf') {
		$analyzed_file_path = $candidate;
		$analyzed_file_name = $temp_name;
		$parser_result = ezcomptaRunPdfParser($candidate);
		if (!$parser_result['ok']) {
			setEventMessages($langs->trans("ErrorPythonParserFailed").': '.$parser_result['error'], null, 'errors');
		}
	} else {
		setEventMessages($langs->trans("ErrorPdfRequired"), null, 'errors');
	}
}

// 3. Create or update BankRecord from reviewed parser form
if ($action == 'create_from_import' && $can_edit) {
	if ($fk_bank <= 0) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("BankAccount")), null, 'errors');
	} else {
		$ref = trim(GETPOST('ref', 'alpha'));
		$ref_ext = trim(GETPOST('ref_ext', 'alpha'));
		$dt_from = GETPOSTDATE('dt_from', '12:00:00', 'tzuserrel');
		$dt_to = GETPOSTDATE('dt_to', '12:00:00', 'tzuserrel');
		$op_bal = GETPOST('opening_balance', 'alpha');
		$cl_bal = GETPOST('closing_balance', 'alpha');
		$tot_deb = GETPOST('total_debit', 'alpha');
		$tot_crd = GETPOST('total_credit', 'alpha');
		$nb_op = GETPOST('nb_operations', 'alpha');
		$staged_file = GETPOST('staged_file', 'alpha');

		if (empty($dt_from) || empty($dt_to)) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Period")), null, 'errors');
		} else {
			$check_sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."bank_record";
			$check_sql .= " WHERE fk_bank = ".((int) $fk_bank);
			$check_sql .= " AND dt_to = '".$db->idate($dt_to)."'";
			$res_ck = $db->query($check_sql);

			$record = new BankRecord($db);
			$existing_id = 0;
			if ($res_ck && ($obj_ck = $db->fetch_object($res_ck))) {
				$existing_id = (int) $obj_ck->rowid;
			}

			if ($existing_id > 0 && $record->fetch($existing_id) > 0) {
				if ($ref !== '') {
					$record->ref = $ref;
				}
				$record->ref_ext = ($ref_ext !== '' ? $ref_ext : null);
				$record->dt_from = $dt_from;
				$record->dt_to = $dt_to;
				$record->opening_balance = ($op_bal !== '' ? price2num($op_bal) : null);
				$record->closing_balance = ($cl_bal !== '' ? price2num($cl_bal) : null);
				$record->total_debit = ($tot_deb !== '' ? price2num($tot_deb) : null);
				$record->total_credit = ($tot_crd !== '' ? price2num($tot_crd) : null);
				$record->nb_operations = ($nb_op !== '' ? GETPOSTINT('nb_operations') : null);
				$res_save = $record->update($user);
			} else {
				$record->fk_bank = $fk_bank;
				$record->dt_from = $dt_from;
				$record->dt_to = $dt_to;
				$record->ref = ($ref !== '' ? $ref : $record->getNextNumRef());
				if ($record->ref === -1 || empty($record->ref)) {
					$record->ref = 'IMP-'.date('YmdHis');
				}
				$record->ref_ext = ($ref_ext !== '' ? $ref_ext : null);
				$record->opening_balance = ($op_bal !== '' ? price2num($op_bal) : null);
				$record->closing_balance = ($cl_bal !== '' ? price2num($cl_bal) : null);
				$record->total_debit = ($tot_deb !== '' ? price2num($tot_deb) : null);
				$record->total_credit = ($tot_crd !== '' ? price2num($tot_crd) : null);
				$record->nb_operations = ($nb_op !== '' ? GETPOSTINT('nb_operations') : null);
				$record->status = BankRecord::STATUS_DRAFT;
				$res_save = $record->create($user);
			}

			if ($res_save > 0 && $record->id > 0) {
				$nb_linked = $record->auto_link_lines();

				// Attach PDF to statement directory if staged safely
				$src_pdf = '';
				if ($staged_file !== '') {
					$base = basename($staged_file);
					if (is_file($preview_dir.'/'.$base)) {
						$src_pdf = $preview_dir.'/'.$base;
						$dest_name = preg_replace('/^u\d+_\d+_/', '', $base);
					} elseif (is_file($temp_folder.'/'.$base)) {
						$src_pdf = $temp_folder.'/'.$base;
						$dest_name = $base;
					}
					if ($src_pdf !== '' && !empty($dest_name)) {
						$target_dir = $conf->bank->dir_output.'/'.$fk_bank.'/statement/'.$record->id;
						if (!is_dir($target_dir)) {
							dol_mkdir($target_dir);
						}
						$target_file = $target_dir.'/'.dol_sanitizeFileName($dest_name);
						dol_copy($src_pdf, $target_file);
						$record->syncLastMainDoc($target_dir, $user);
						if (strpos($src_pdf, $preview_dir) === 0 && is_file($src_pdf)) {
							@unlink($src_pdf);
						}
					}
				}

				setEventMessages($langs->trans("RecordSaved").' — '.$langs->trans("LinesLinkedCount", max(0, (int) $nb_linked)), null, 'mesgs');
				header("Location: ".dol_buildpath('/ezcompta/bankstatement_card.php', 1).'?mainmenu=accountancy&id='.$record->id);
				exit;
			} else {
				setEventMessages($record->error, $record->errors, 'errors');
			}
		}
	}
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImportBankStatementsTitle");
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-ezcompta page-bankstatement-import');

print load_fiche_titre($title, '', 'fa-file-import');

// Upload & Python test form
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy" enctype="multipart/form-data">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="analyze_pdf">';

print '<table class="border centpercent tableforfieldcreate">';
print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans("BankAccount").'</td><td>';
if (empty($reconcilable_accounts)) {
	print '<span class="warning">'.$langs->trans("NoReconcilableBankAccount").'</span>';
} else {
	print '<select name="fk_bank" class="flat minwidth300" required>';
	foreach ($reconcilable_accounts as $acc_id => $acc) {
		$sel = ($acc_id == $fk_bank) ? ' selected' : '';
		print '<option value="'.$acc_id.'"'.$sel.'>'.dol_escape_htmltag($acc->display_name).'</option>';
	}
	print '</select>';
}
print '</td></tr>';

print '<tr><td class="fieldrequired">'.$langs->trans("OfficialStatement").' (PDF)</td><td>';
print '<input type="file" name="statement_pdf" accept=".pdf" required>';
print '</td></tr>';
print '</table>';

print '<div class="center marginbottomonly">';
print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans("AnalyzePdfWithPython")).'">';
print '</div>';
print '</form>';

// Display Python analysis preview + editable creation form
if (is_array($parser_result)) {
	print '<hr>';
	print load_fiche_titre($langs->trans("PythonParserResult").' &mdash; '.dol_escape_htmltag($analyzed_file_name), '', 'fa-cogs');

	print '<div class="fichecenter">';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefield">'.$langs->trans("PythonExecutable").'</td><td><code>'.dol_escape_htmltag($parser_result['python'] !== '' ? $parser_result['python'] : '-').'</code> (exit: '.((int) $parser_result['exit_code']).')</td></tr>';
	print '<tr><td>'.$langs->trans("PythonParserRawJson").'</td><td><pre class="small margin0" style="white-space:pre-wrap;background:#f7f9fc;padding:8px;border:1px solid #dde3ec;border-radius:4px;">'.dol_escape_htmltag($parser_result['raw_stdout'] !== '' ? $parser_result['raw_stdout'] : $parser_result['raw_stderr']).'</pre></td></tr>';
	print '</table>';
	print '</div><br>';

	if ($parser_result['ok'] && is_array($parser_result['data'])) {
		$data = $parser_result['data'];
		$dt_start_ts = ezcomptaParseImportDate(!empty($data['dt_start']) ? (string) $data['dt_start'] : '');
		$dt_end_ts = ezcomptaParseImportDate(!empty($data['dt_end']) ? (string) $data['dt_end'] : '');
		if (empty($dt_start_ts) && !empty($dt_end_ts)) {
			$dt_start_ts = dol_mktime(12, 0, 0, (int) dol_print_date($dt_end_ts, '%m'), 1, (int) dol_print_date($dt_end_ts, '%Y'));
		}

		$probe = new BankRecord($db);
		$probe->fk_bank = $fk_bank;
		$probe->dt_from = $dt_start_ts ? $dt_start_ts : dol_now();
		$probe->dt_to = $dt_end_ts ? $dt_end_ts : dol_now();
		$suggested_ref = $probe->getNextNumRef();
		if ($suggested_ref === -1 || empty($suggested_ref)) {
			$suggested_ref = '';
		}

		// Check if statement already exists for this account and dt_to
		if (!empty($dt_end_ts) && $fk_bank > 0) {
			$sql_ex = "SELECT rowid, ref FROM ".MAIN_DB_PREFIX."bank_record WHERE fk_bank = ".((int) $fk_bank)." AND dt_to = '".$db->idate($dt_end_ts)."'";
			$res_ex = $db->query($sql_ex);
			if ($res_ex && ($obj_ex = $db->fetch_object($res_ex))) {
				print '<div class="warning marginbottom">'.$langs->trans("StatementAlreadyExistsForEndDate", dol_escape_htmltag($obj_ex->ref)).'</div>';
				$suggested_ref = $obj_ex->ref;
			}
		}

		print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="create_from_import">';
		print '<input type="hidden" name="fk_bank" value="'.$fk_bank.'">';
		print '<input type="hidden" name="staged_file" value="'.dol_escape_htmltag(basename($analyzed_file_path)).'">';

		print '<table class="border centpercent">';
		print '<tr><td class="titlefield fieldrequired">'.$langs->trans("Ref").'</td><td><input type="text" name="ref" class="minwidth150" value="'.dol_escape_htmltag((string) $suggested_ref).'"></td></tr>';
		print '<tr><td>'.$langs->trans("BankStatementRefExt").'</td><td><input type="text" name="ref_ext" class="minwidth150" value="'.dol_escape_htmltag(!empty($data['ref']) ? (string) $data['ref'] : '').'"></td></tr>';
		print '<tr><td class="fieldrequired">'.$langs->trans("Period").'</td><td>';
		print $form->selectDate($probe->dt_from, 'dt_from').' '.$langs->trans("To").' '.$form->selectDate($probe->dt_to, 'dt_to');
		print '</td></tr>';
		print '<tr><td>'.$langs->trans("InitialBalance").'</td><td><input type="text" name="opening_balance" class="width125 right" value="'.dol_escape_htmltag(isset($data['opening_balance']) && $data['opening_balance'] !== null ? price2num($data['opening_balance']) : '').'"></td></tr>';
		print '<tr><td>'.$langs->trans("EndingBalance").'</td><td><input type="text" name="closing_balance" class="width125 right" value="'.dol_escape_htmltag(isset($data['closing_balance']) && $data['closing_balance'] !== null ? price2num($data['closing_balance']) : '').'"></td></tr>';
		print '<tr><td>'.$langs->trans("TotalDebit").'</td><td><input type="text" name="total_debit" class="width125 right" value="'.dol_escape_htmltag(isset($data['total_debit']) && $data['total_debit'] !== null ? price2num($data['total_debit']) : '').'"></td></tr>';
		print '<tr><td>'.$langs->trans("TotalCredit").'</td><td><input type="text" name="total_credit" class="width125 right" value="'.dol_escape_htmltag(isset($data['total_credit']) && $data['total_credit'] !== null ? price2num($data['total_credit']) : '').'"></td></tr>';
		print '<tr><td>'.$langs->trans("NbOfOperations").'</td><td><input type="number" name="nb_operations" class="width100 right" value="'.dol_escape_htmltag(isset($data['nb_operations']) && $data['nb_operations'] !== null ? (string) ((int) $data['nb_operations']) : '').'"></td></tr>';
		print '</table>';

		if ($can_edit) {
			print '<div class="center margintoponly">';
			print '<input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans("ConfirmCreateFromImport")).'">';
			print '</div>';
		}
		print '</form>';
	}
}

// Temporary folder list (documents/banque-temporaire)
print '<hr>';
print load_fiche_titre($langs->trans("TempPdfFolder").' (<code>'.dol_escape_htmltag($temp_folder).'</code>)', '', 'fa-folder-open');
$temp_pdfs = is_dir($temp_folder) ? (glob($temp_folder.'/*.pdf') ?: array()) : array();
if (empty($temp_pdfs)) {
	print '<div class="opacitymedium">'.$langs->trans("NoPdfInTempFolder", dol_escape_htmltag($temp_folder)).'</div>';
} else {
	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th class="liste_titre">'.$langs->trans("File").'</th>';
	print '<th class="liste_titre right">'.$langs->trans("Size").'</th>';
	print '<th class="liste_titre center">'.$langs->trans("Date").'</th>';
	print '<th class="liste_titre center">'.$langs->trans("Action").'</th>';
	print '</tr>';
	foreach ($temp_pdfs as $tfile) {
		$tname = basename($tfile);
		$analyze_url = $_SERVER["PHP_SELF"].'?mainmenu=accountancy&action=analyze_temp&fk_bank='.$fk_bank.'&temp_file='.urlencode($tname);
		print '<tr class="oddeven">';
		print '<td>'.dol_escape_htmltag($tname).'</td>';
		print '<td class="right">'.dol_print_size(filesize($tfile), 1, 1).'</td>';
		print '<td class="center">'.dol_print_date(filemtime($tfile), 'dayhour').'</td>';
		print '<td class="center"><a class="button button-small" href="'.$analyze_url.'"><span class="fas fa-magic paddingright"></span>'.$langs->trans("AnalyzeFile").'</a></td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
}

llxFooter();
$db->close();
