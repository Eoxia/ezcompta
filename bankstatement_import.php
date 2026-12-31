<?php
/*
 * Copyright (C) 2026 Laurent MAGNIN <laurent.magnin@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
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
 * \brief       Import bank operations (OFX, CAMT.053, CSV) strictly into Dolibarr llx_bank_import table.
 */

// Load Dolibarr environment
$res = 0;
if (!empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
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

require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
if (isModEnabled('category')) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcategory.class.php';
}
dol_include_once('/ezcompta/class/bankrecord.class.php');
dol_include_once('/ezcompta/class/bankrecordline.class.php');
dol_include_once('/ezcompta/class/bankstatementimporter.class.php');
dol_include_once('/ezcompta/lib/ezcompta_bankstatement.lib.php');

// Security check
if (!$user->hasRight('ezcompta', 'bankrecord', 'read')) {
	accessforbidden();
}

$langs->loadLangs(array("banks", "bills", "categories", "compta", "ezcompta@ezcompta", "other"));

$action = GETPOST('action', 'aZ09');
$mode = GETPOST('mode', 'aZ09');
if (!in_array($mode, array('', 'upload', 'list'), true)) {
	$mode = ($mode === 'mass') ? 'upload' : '';
}
$massaction = GETPOST('massaction', 'alpha');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'ezcomptabankimportlist';

$fk_bank = GETPOSTINT('fk_bank');
$import_token = GETPOST('import_token', 'aZ09');
$lineid = GETPOSTINT('lineid');
$importCategories = isModEnabled('category') ? array_map('intval', GETPOST('categories', 'array:int')) : array();

$search_rowid = GETPOST('search_rowid', 'alpha');
$search_source = GETPOST('search_source', 'aZ09');
if (!in_array($search_source, array('', 'ofx', 'camt053', 'csv', 'manual', 'from_statement'), true)) {
	$search_source = '';
}
$search_account = GETPOSTISSET('search_account') ? GETPOSTINT('search_account') : $fk_bank;
$search_bdate_start = GETPOSTDATE('search_bdate_start', '', 'tzuserrel');
$search_bdate_end = GETPOSTDATE('search_bdate_end', '', 'tzuserrel');
$search_vdate_start = GETPOSTDATE('search_vdate_start', '', 'tzuserrel');
$search_vdate_end = GETPOSTDATE('search_vdate_end', '', 'tzuserrel');
$search_label = GETPOST('search_label', 'alpha');
$search_counterparty = GETPOST('search_counterparty', 'alpha');
$search_ref = GETPOST('search_ref', 'alpha');
$search_debit = GETPOST('search_debit', 'alpha');
$search_credit = GETPOST('search_credit', 'alpha');
$search_import_key = GETPOST('search_import_key', 'alpha');
$search_linked = GETPOST('search_linked', 'alpha');
$search_stmt_ref = GETPOST('search_stmt_ref', 'alpha');
$search_category_array = array();
$searchCategoryBankimportOperator = 0;
if (isModEnabled('category')) {
	$search_category_array = array_map('intval', GETPOST('search_category_bankimport_list', 'array:int'));
	if (empty($search_category_array) && GETPOSTINT('search_category_bankimport') > 0) {
		$search_category_array = array(GETPOSTINT('search_category_bankimport'));
	}
	if (GETPOSTISSET('formfilteraction')) {
		$searchCategoryBankimportOperator = GETPOSTINT('search_category_bankimport_operator');
	}
}

$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTINT('page');
if (empty($page) || $page == -1) {
	$page = 0;
}
$offset = $limit * $page;
$allowedSortFields = array('bi.rowid', 'bi.id_account', 'bi.bdate', 'bi.vdate', 'bi.label', 'bi.counterparty_name', 'bi.amount_debit', 'bi.amount_credit', 'bi.import_key', 'br.ref');
if (empty($sortfield) || !in_array($sortfield, $allowedSortFields, true)) {
	$sortfield = 'bi.bdate';
}
if (empty($sortorder) || !in_array(strtoupper($sortorder), array('ASC', 'DESC'), true)) {
	$sortorder = 'DESC';
} else {
	$sortorder = strtoupper($sortorder);
}

$can_write = $user->hasRight('ezcompta', 'bankrecord', 'write');
$can_delete = $user->hasRight('ezcompta', 'bankrecord', 'delete');
if ($mode === 'upload' && !$can_write) {
	accessforbidden();
}

$arrayfields = array(
	'bi.rowid'                    => array('label' => $langs->trans("LineId"), 'checked' => '1', 'position' => 10),
	'origin'                      => array('label' => $langs->trans("Origin"), 'checked' => '1', 'position' => 20),
	'bi.id_account'               => array('label' => $langs->trans("BankAccount"), 'checked' => '1', 'position' => 30),
	'bi.bdate'                    => array('label' => $langs->trans("Date"), 'checked' => '1', 'position' => 40),
	'bi.vdate'                    => array('label' => $langs->trans("ValueDate"), 'checked' => '1', 'position' => 50),
	'bi.label'                    => array('label' => $langs->trans("Label"), 'checked' => '1', 'position' => 60),
	'bi.counterparty_name'        => array('label' => $langs->trans("Counterparty"), 'checked' => '0', 'position' => 65),
	'ref_iso'                     => array('label' => $langs->trans("IsoRef").' / FITID', 'checked' => '1', 'position' => 70),
	'bi.amount_debit'             => array('label' => $langs->trans("Debit"), 'checked' => '1', 'position' => 80),
	'bi.amount_credit'            => array('label' => $langs->trans("Credit"), 'checked' => '1', 'position' => 90),
	'bi.import_key'               => array('label' => $langs->trans("ImportBatchKey"), 'checked' => '0', 'position' => 95),
	'categories'                  => array('label' => $langs->trans("Categories"), 'checked' => '1', 'enabled' => isModEnabled('category') ? '1' : '0', 'position' => 97),
	'bi.fk_bank_record_statement' => array('label' => $langs->trans("BankStatement"), 'checked' => '1', 'position' => 100),
);
$arrayfields = dol_sort_array($arrayfields, 'position');

$reconcilable_accounts = ezcomptaLoadReconcilableAccounts($db);

$temp_dir = (!empty($conf->ezcompta) && !empty($conf->ezcompta->dir_temp)) ? $conf->ezcompta->dir_temp : DOL_DATA_ROOT.'/ezcompta/temp';
$importer = new BankStatementImporter($db);

/** @var array<string,mixed>|null $parsed_preview */
$parsed_preview = null;
$staged_filename = '';
$staged_filepath = '';

if ($import_token !== '' && preg_match('/^[a-f0-9]{16,64}$/', $import_token)) {
	$candidate = $temp_dir.'/bankimport_'.((int) $user->id).'_'.$import_token.'.dat';
	if (dol_is_file($candidate)) {
		$staged_filepath = $candidate;
		$sessKey = 'ezcompta_import_name_'.$import_token;
		$staged_filename = !empty($_SESSION[$sessKey]) ? (string) $_SESSION[$sessKey] : basename($candidate);
	}
}


/*
 * Actions
 */

if (GETPOST('cancel', 'alpha') && $action === 'list') {
	$massaction = '';
}
if (!GETPOST('confirmmassaction', 'alpha') && $massaction != 'presend' && $massaction != 'confirm_presend') {
	$massaction = '';
}

$object = new BankRecordLine($db);
include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';

// Purge search criteria
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	$search_rowid = '';
	$search_source = '';
	$search_account = 0;
	$search_bdate_start = null;
	$search_bdate_end = null;
	$search_vdate_start = null;
	$search_vdate_end = null;
	$search_label = '';
	$search_counterparty = '';
	$search_ref = '';
	$search_debit = '';
	$search_credit = '';
	$search_import_key = '';
	$search_linked = '';
	$search_stmt_ref = '';
	$search_category_array = array();
	$searchCategoryBankimportOperator = 0;
	$toselect = array();
}

// Inline tags update for a single imported line
if ($action == 'updatetags' && $can_write && isModEnabled('category') && $lineid > 0) {
	$lineObj = new BankRecordLine($db);
	if ($lineObj->fetch($lineid) > 0) {
		$lineCats = array_map('intval', GETPOST('line_categories', 'array:int'));
		$resTag = $lineObj->setCategories($lineCats);
		if ($resTag >= 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($lineObj->error, $lineObj->errors, 'errors');
		}
	}
	$action = 'list';
	$lineid = 0;
}

// Mass affect tag action (Dolibarr preaffecttag -> affecttag)
if ($action == 'affecttag' && $confirm == 'yes' && $can_write && isModEnabled('category')) {
	$arrayofselected = is_array($toselect) ? array_unique(array_map('intval', $toselect)) : array();
	$arrayofselected = array_filter($arrayofselected, function ($v) {
		return $v > 0;
	});
	$contcats = array_map('intval', GETPOST('contcats_bankimport', 'array:int'));
	if (empty($arrayofselected)) {
		setEventMessages($langs->trans("NoRecordSelected"), null, 'warnings');
	} else {
		$nbok = 0;
		$db->begin();
		$errorTag = 0;
		foreach ($arrayofselected as $toselectid) {
			$lineTmp = new BankRecordLine($db);
			if ($lineTmp->fetch($toselectid) > 0) {
				$resTag = $lineTmp->setCategoriesCommon($contcats, 'bankimport', false);
				if ($resTag >= 0) {
					$nbok++;
				} else {
					setEventMessages($lineTmp->error, $lineTmp->errors, 'errors');
					$errorTag++;
					break;
				}
			}
		}
		if (!$errorTag) {
			$db->commit();
			setEventMessages($langs->trans("RecordsModified", (string) $nbok), null, 'mesgs');
			$toselect = array();
		} else {
			$db->rollback();
		}
	}
	$massaction = '';
	$action = 'list';
}

// Inline add line directly into llx_bank_import
if ($action == 'addline' && $can_write) {
	$addFkBank = GETPOSTINT('add_fk_bank');
	$addBdate = GETPOSTDATE('add_bdate', '', 'tzuserrel');
	$addVdate = GETPOSTDATE('add_vdate', '', 'tzuserrel');
	$addLabel = trim(GETPOST('add_label', 'alphanohtml'));
	$addCounterparty = trim(GETPOST('add_counterparty', 'alphanohtml'));
	$addRef = trim(GETPOST('add_ref', 'alphanohtml'));
	$addDebitStr = trim(GETPOST('add_debit', 'alpha'));
	$addCreditStr = trim(GETPOST('add_credit', 'alpha'));
	$addCategories = isModEnabled('category') ? array_map('intval', GETPOST('add_categories', 'array:int')) : array();

	$debVal = ($addDebitStr !== '') ? abs((float) price2num($addDebitStr)) : 0.0;
	$crdVal = ($addCreditStr !== '') ? abs((float) price2num($addCreditStr)) : 0.0;
	$signedAmt = ($crdVal > 0 && $debVal == 0.0) ? $crdVal : (($debVal > 0 && $crdVal == 0.0) ? -$debVal : ($crdVal - $debVal));

	if ($addFkBank <= 0) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("BankAccount")), null, 'errors');
		$action = 'createline';
	} elseif (empty($addBdate)) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Date")), null, 'errors');
		$action = 'createline';
	} elseif ($addLabel === '') {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Label")), null, 'errors');
		$action = 'createline';
	} elseif (abs($signedAmt) < 0.00001) {
		setEventMessages($langs->trans("ErrorAmountRequired"), null, 'errors');
		$action = 'createline';
	} else {
		$newLine = new BankRecordLine($db);
		$newLine->id_account = $addFkBank;
		$newLine->fk_bank_record_import = null;
		$newLine->fk_bank_record_statement = null;
		$newLine->bdate = (int) $addBdate;
		$newLine->vdate = !empty($addVdate) ? (int) $addVdate : (int) $addBdate;
		$newLine->label = $addLabel;
		$newLine->label_origin = $addLabel;
		$newLine->record_type = ($signedAmt < 0 ? 'DEBIT' : 'CREDIT');
		$newLine->record_type_origin = 'MANUAL';
		$newLine->counterparty_name = ($addCounterparty !== '' ? $addCounterparty : null);
		$newLine->fitid = ($addRef !== '' ? $addRef : null);
		$newLine->amount = $signedAmt;
		$newLine->original_amount = $signedAmt;
		$newLine->original_currency = 'EUR';
		$newLine->status = BankRecordLine::STATUS_IMPORTED;
		$newLine->import_key = dol_print_date(dol_now(), '%Y%m%d%H%M%S');

		$newId = $newLine->create($user);
		if ($newId > 0) {
			if (!empty($addCategories) && isModEnabled('category')) {
				$newLine->setCategories($addCategories);
			}
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
			header("Location: ".$_SERVER["PHP_SELF"].'?mainmenu=accountancy'.($mode !== '' ? '&mode='.urlencode($mode) : ''));
			exit;
		} else {
			setEventMessages($newLine->error, $newLine->errors, 'errors');
			$action = 'createline';
		}
	}
}

// Mass delete (soft-delete strictly unlinked imported lines)
if (($massaction == 'delete' || ($action == 'delete' && $confirm == 'yes')) && $can_delete) {
	$arrayofselected = is_array($toselect) ? array_unique(array_map('intval', $toselect)) : array();
	$arrayofselected = array_filter($arrayofselected, function ($v) {
		return $v > 0;
	});
	if (empty($arrayofselected)) {
		setEventMessages($langs->trans("NoRecordSelected"), null, 'warnings');
	} else {
		$inIds = implode(',', $arrayofselected);
		$sqlDel = "UPDATE ".MAIN_DB_PREFIX."bank_import SET deleted_date = '".$db->idate(dol_now())."', fk_user_modif = ".((int) $user->id);
		$sqlDel .= " WHERE rowid IN (".$inIds.")";
		$sqlDel .= " AND deleted_date IS NULL";
		$sqlDel .= " AND fk_bank_record_statement IS NULL";
		$sqlDel .= " AND ".ezcomptaGetImportedBankLineSqlCondition();
		$resDel = $db->query($sqlDel);
		if ($resDel) {
			$deletedCount = $db->affected_rows($resDel);
			$skippedCount = count($arrayofselected) - $deletedCount;
			if ($deletedCount > 0) {
				setEventMessages($langs->trans("BankImportLinesDeleted", (string) $deletedCount), null, 'mesgs');
			}
			if ($skippedCount > 0) {
				setEventMessages($langs->trans("DeleteUnlinkedImportedLinesSkipped", (string) $skippedCount), null, 'warnings');
			}
			$toselect = array();
		} else {
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
	$massaction = '';
}

if ($action == 'cancel' && $staged_filepath !== '') {
	dol_delete_file($staged_filepath, 0, 0, 0, null, false, 0);
	unset($_SESSION['ezcompta_import_name_'.$import_token]);
	$staged_filepath = '';
	$import_token = '';
	$action = '';
}

if ($action == 'preview' && $can_write) {
	if (!empty($_FILES['import_file']['tmp_name']) && !empty($_FILES['import_file']['name'])) {
		if (!dol_is_dir($temp_dir)) {
			dol_mkdir($temp_dir);
		}
		if ($staged_filepath !== '') {
			dol_delete_file($staged_filepath, 0, 0, 0, null, false, 0);
		}
		$import_token = bin2hex(random_bytes(16));
		$staged_filepath = $temp_dir.'/bankimport_'.((int) $user->id).'_'.$import_token.'.dat';
		$staged_filename = dol_sanitizeFileName((string) $_FILES['import_file']['name']);
		$moveRes = dol_move_uploaded_file($_FILES['import_file']['tmp_name'], $staged_filepath, 1);
		if ($moveRes > 0) {
			$_SESSION['ezcompta_import_name_'.$import_token] = $staged_filename;
		} else {
			setEventMessages($langs->trans("ErrorFileNotUploaded"), null, 'errors');
			$staged_filepath = '';
			$import_token = '';
		}
	} elseif ($staged_filepath === '') {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("File")), null, 'errors');
	}

	if ($staged_filepath !== '') {
		$parsed_preview = $importer->parseFile($staged_filepath, $staged_filename);
		if ($parsed_preview === null) {
			setEventMessages($langs->trans($importer->error), null, 'errors');
			dol_delete_file($staged_filepath, 0, 0, 0, null, false, 0);
			unset($_SESSION['ezcompta_import_name_'.$import_token]);
			$staged_filepath = '';
			$import_token = '';
		} else {
			// Auto-detect bank account from IBAN / AcctID if not specified yet
			if ($fk_bank <= 0 && !empty($parsed_preview['statements'][0])) {
				$firstStmt = $parsed_preview['statements'][0];
				$detectedAcc = $importer->detectMatchingBankAccount((string) $firstStmt['iban'], (string) $firstStmt['acct_id']);
				if ($detectedAcc > 0) {
					$fk_bank = $detectedAcc;
				}
			}
			// Mark duplicates if account is known
			if ($fk_bank > 0) {
				foreach ($parsed_preview['statements'] as &$stmtRef) {
					$stmtRef['dup_stats'] = $importer->markDuplicates($fk_bank, $stmtRef['lines']);
				}
				unset($stmtRef);
			}
		}
	}
}

if ($action == 'confirm_import' && $can_write) {
	if ($staged_filepath === '') {
		setEventMessages($langs->trans("ErrorFileNotFound"), null, 'errors');
		$action = '';
	} elseif ($fk_bank <= 0) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("BankAccount")), null, 'errors');
		$parsed_preview = $importer->parseFile($staged_filepath, $staged_filename);
		$action = 'preview';
	} else {
		$parsed = $importer->parseFile($staged_filepath, $staged_filename);
		if ($parsed === null) {
			setEventMessages($langs->trans($importer->error), null, 'errors');
			$action = '';
		} else {
			$summary = $importer->importStatements($user, $fk_bank, $parsed, $importCategories);
			if ($summary === null) {
				setEventMessages($langs->trans($importer->error), $importer->errors, 'errors');
				$parsed_preview = $parsed;
				foreach ($parsed_preview['statements'] as &$stmtRef) {
					$stmtRef['dup_stats'] = $importer->markDuplicates($fk_bank, $stmtRef['lines']);
				}
				unset($stmtRef);
				$action = 'preview';
			} else {
				dol_delete_file($staged_filepath, 0, 0, 0, null, false, 0);
				unset($_SESSION['ezcompta_import_name_'.$import_token]);

				setEventMessages(
					$langs->trans(
						"BankImportTableResultSummary",
						(string) $summary['inserted'],
						(string) $summary['duplicates']
					),
					null,
					'mesgs'
				);

				header("Location: ".$_SERVER["PHP_SELF"].'?mainmenu=accountancy&mode='.urlencode($mode).'&fk_bank='.$fk_bank);
				exit;
			}
		}
	}
}

/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImportOFXCamt053Title");
if ($mode === 'list') {
	$title = $langs->trans("BankImportListMenu");
} elseif ($mode === 'upload') {
	$title = $langs->trans("NewBankImportLinesMenu");
}
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-ezcompta page-bankstatement-import');

$rightButtons = '';
if ($mode !== 'list') {
	$rightButtons .= '<a class="btnTitle" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&mode=list" title="'.$langs->trans("BankImportListMenu").'">';
	$rightButtons .= '<span class="fas fa-table paddingright"></span>'.$langs->trans("BankImportListMenu");
	$rightButtons .= '</a> ';
}
$rightButtons .= '<a class="btnTitle" href="'.dol_buildpath('/ezcompta/bankstatement_dashboard.php', 1).'?mainmenu=accountancy" title="'.$langs->trans("Dashboard").'">';
$rightButtons .= '<span class="fas fa-th-large paddingright"></span>'.$langs->trans("Dashboard");
$rightButtons .= '</a> ';
$rightButtons .= '<a class="btnTitle" href="'.dol_buildpath('/ezcompta/bankstatement_list.php', 1).'?mainmenu=accountancy" title="'.$langs->trans("BankStatements").'">';
$rightButtons .= '<span class="fas fa-list paddingright"></span>'.$langs->trans("BankStatements");
$rightButtons .= '</a>';

print load_fiche_titre($title, $rightButtons, 'fa-file-import');

if ($mode !== 'list') {
	$tipsHtml = '<b>'.$langs->transnoentities("ImportBankTipsTitle").'</b><br><br>'
		.$langs->transnoentities("ImportBankTipsOfx").'<br><br>'
		.$langs->transnoentities("ImportBankTipsCamt").'<br><br>'
		.$langs->transnoentities("ImportBankTipsCsv");

	// Single-File Upload & Preview Form
	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy" enctype="multipart/form-data">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="preview">';
	print '<input type="hidden" name="mode" value="'.dol_escape_htmltag($mode).'">';
	if ($import_token !== '') {
		print '<input type="hidden" name="import_token" value="'.dol_escape_htmltag($import_token).'">';
	}

	print dol_get_fiche_head(array(), '');
	print '<table class="border centpercent tableforfield">';

	// Bank account
	print '<tr><td class="titlefieldfield required">'.$langs->trans("BankAccount").'</td><td>';
	print '<select name="fk_bank" class="flat minwidth300">';
	print '<option value="0">-- '.$langs->trans("AutoDetectByIban").' --</option>';
	foreach ($reconcilable_accounts as $accId => $acc) {
		$sel = ($accId == $fk_bank) ? ' selected' : '';
		print '<option value="'.$accId.'"'.$sel.'>'.dol_escape_htmltag($acc->display_name).'</option>';
	}
	print '</select>';
	print '</td></tr>';

	// File input with standard Dolibarr help tooltip
	print '<tr><td class="required">'.$form->textwithpicto($langs->trans("BankImportFileLabel"), $tipsHtml, 1, 'help').'</td><td>';
	print '<input type="file" name="import_file" class="flat" accept=".ofx,.qfx,.xml,.csv">';
	if ($staged_filename !== '') {
		print ' <span class="badge badge-info marginleftonly"><span class="fas fa-file-code paddingright"></span>'.dol_escape_htmltag($staged_filename).'</span>';
	}
	print '</td></tr>';

	if (isModEnabled('category')) {
		print '<tr><td>'.$langs->trans("Categories").'</td><td>';
		print $form->selectCategories('bankimport', 'categories', null);
		print '</td></tr>';
	}

	print '</table>';
	print dol_get_fiche_end();

	print '<div class="center marginbottomonly">';
	print '<input type="submit" class="button" value="'.$langs->trans("AnalyzeBankFile").'">';
	if ($staged_filepath !== '') {
		print ' <a class="button button-cancel" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&mode='.urlencode($mode).'&action=cancel&import_token='.urlencode($import_token).'&token='.newToken().'">'.$langs->trans("Cancel").'</a>';
	}
	print '</div>';
	print '</form>';
}

// Preview section
if ($parsed_preview !== null && !empty($parsed_preview['statements'])) {
	print '<br>';
	$totalNew = 0;
	foreach ($parsed_preview['statements'] as $stmtIdx => $stmtData) {
		$dupStats = isset($stmtData['dup_stats']) ? $stmtData['dup_stats'] : array('total' => count($stmtData['lines']), 'new' => count($stmtData['lines']), 'duplicate' => 0);
		$totalNew += (int) $dupStats['new'];

		print load_fiche_titre(
			$langs->trans("StatementPreviewHeading", ((int) $stmtIdx + 1), (string) $stmtData['format']),
			'',
			'fa-file-alt'
		);

		print '<div class="fichecenter">';
		print '<table class="border centpercent tableforfield">';
		print '<tr><td class="titlefieldfield">'.$langs->trans("Format").'</td><td><span class="badge badge-info">'.dol_escape_htmltag((string) $stmtData['format']).'</span></td>';
		print '<td class="titlefieldfield">'.$langs->trans("BankStatementRefExt").'</td><td>'.(!empty($stmtData['ref_ext']) ? dol_escape_htmltag((string) $stmtData['ref_ext']) : '&mdash;').'</td></tr>';

		print '<tr><td>IBAN / '.$langs->trans("Account").'</td><td>'.(!empty($stmtData['iban']) ? dol_escape_htmltag((string) $stmtData['iban']) : (!empty($stmtData['acct_id']) ? dol_escape_htmltag((string) $stmtData['acct_id']) : '&mdash;')).'</td>';
		print '<td>'.$langs->trans("Period").'</td><td>';
		if (!empty($stmtData['dt_from']) && !empty($stmtData['dt_to'])) {
			print dol_print_date((int) $stmtData['dt_from'], 'day').' '.$langs->trans("To").' '.dol_print_date((int) $stmtData['dt_to'], 'day');
		} else {
			print '&mdash;';
		}
		print '</td></tr>';

		print '<tr><td>'.$langs->trans("InitialBalance").'</td><td>'.($stmtData['opening_balance'] !== null ? price((float) $stmtData['opening_balance']) : '&mdash;').'</td>';
		print '<td>'.$langs->trans("EndingBalance").'</td><td>'.($stmtData['closing_balance'] !== null ? price((float) $stmtData['closing_balance']) : '&mdash;').'</td></tr>';

		print '<tr><td>'.$langs->trans("TotalDebit").' / '.$langs->trans("TotalCredit").'</td>';
		print '<td><span class="color-danger bold">- '.price((float) $stmtData['total_debit']).'</span> / <span class="color-success bold">+ '.price((float) $stmtData['total_credit']).'</span></td>';
		print '<td>'.$langs->trans("NbOfOperations").'</td>';
		print '<td><b>'.((int) $dupStats['total']).'</b> (<span class="color-success bold">'.((int) $dupStats['new']).' '.$langs->trans("NewLinesShort").'</span>, <span class="opacitymedium">'.((int) $dupStats['duplicate']).' '.$langs->trans("DuplicatesShort").'</span>)</td></tr>';
		print '</table>';
		print '</div>';

		// Operations preview table
		print '<div class="div-table-responsive margintoponly">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<th>'.$langs->trans("Date").'</th>';
		print '<th>'.$langs->trans("ValueDate").'</th>';
		print '<th>'.$langs->trans("Label").'</th>';
		print '<th>'.$langs->trans("Counterparty").'</th>';
		print '<th>'.$langs->trans("IsoRef").' / FITID</th>';
		print '<th class="right">'.$langs->trans("Debit").'</th>';
		print '<th class="right">'.$langs->trans("Credit").'</th>';
		print '<th class="center">'.$langs->trans("Status").'</th>';
		print '</tr>';

		if (!empty($stmtData['lines'])) {
			foreach ($stmtData['lines'] as $ln) {
				$isDup = !empty($ln['is_duplicate']);
				$amt = (float) $ln['amount'];
				$refCol = !empty($ln['end_to_end_id']) ? $ln['end_to_end_id'] : (!empty($ln['acct_svcr_ref']) ? $ln['acct_svcr_ref'] : (!empty($ln['fitid']) ? $ln['fitid'] : (!empty($ln['check_number']) ? $ln['check_number'] : '')));
				print '<tr class="oddeven'.($isDup ? ' opacitymedium' : '').'">';
				print '<td class="nowrap">'.dol_print_date((int) $ln['bdate'], 'day').'</td>';
				print '<td class="nowrap">'.dol_print_date((int) $ln['vdate'], 'day').'</td>';
				print '<td><b>'.dol_escape_htmltag((string) $ln['label']).'</b>';
				if (!empty($ln['note'])) {
					print '<div class="font-small opacitymedium">'.dol_escape_htmltag((string) dol_trunc((string) $ln['note'], 120)).'</div>';
				}
				print '</td>';
				print '<td>'.(!empty($ln['counterparty_name']) ? dol_escape_htmltag((string) $ln['counterparty_name']) : '&mdash;').'</td>';
				print '<td class="nowrap font-small">'.($refCol !== '' ? dol_escape_htmltag((string) $refCol) : '&mdash;').'</td>';
				print '<td class="right nowrap color-danger">'.($amt < 0 ? price(abs($amt)) : '').'</td>';
				print '<td class="right nowrap color-success">'.($amt > 0 ? price($amt) : '').'</td>';
				print '<td class="center nowrap">';
				if ($isDup) {
					print '<span class="badge badge-status5">'.$langs->trans("DuplicateIgnored").'</span>';
				} else {
					print '<span class="badge badge-status4">'.$langs->trans("NewLineToImport").'</span>';
				}
				print '</td>';
				print '</tr>';
			}
		} else {
			print '<tr><td colspan="8" class="center opacitymedium">'.$langs->trans("NoRecordFound").'</td></tr>';
		}

		print '</table>';
		print '</div>';
	}

	// Confirm import button
	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="confirm_import">';
	print '<input type="hidden" name="mode" value="'.dol_escape_htmltag($mode).'">';
	print '<input type="hidden" name="import_token" value="'.dol_escape_htmltag($import_token).'">';
	print '<input type="hidden" name="fk_bank" value="'.$fk_bank.'">';
	if (!empty($importCategories)) {
		foreach ($importCategories as $impCatId) {
			print '<input type="hidden" name="categories[]" value="'.((int) $impCatId).'">';
		}
	}

	print '<div class="center margintoponly marginbottomonly">';
	if ($fk_bank <= 0) {
		print '<div class="warning marginbottom">'.$langs->trans("WarningSelectBankAccountToConfirmImport").'</div>';
	} else {
		print '<input type="submit" class="button button-save" value="'.$langs->trans("ConfirmBankImport", (string) $totalNew).'"> ';
	}
	print '<a class="button button-cancel" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&mode='.urlencode($mode).'&action=cancel&import_token='.urlencode($import_token).'&token='.newToken().'">'.$langs->trans("Cancel").'</a>';
	print '</div>';
	print '</form>';
}

// Standard Dolibarr List strictly for imported bank lines in llx_bank_import (excludes manual statement lines)
$sqlWhere = " WHERE bi.deleted_date IS NULL";
$sqlWhere .= " AND ".ezcomptaGetImportedBankLineSqlCondition('bi');
if ($search_rowid !== '') {
	$sqlWhere .= natural_search('bi.rowid', $search_rowid, 1);
}
if ($search_source === 'ofx') {
	$sqlWhere .= " AND (bi.fitid IS NOT NULL OR bi.datas LIKE '%<STMTTRN>%')";
} elseif ($search_source === 'camt053') {
	$sqlWhere .= " AND bi.fitid IS NULL AND UPPER(COALESCE(bi.record_type_origin, '')) <> 'CSV' AND (bi.datas LIKE '%<Ntry%' OR bi.datas LIKE '%<TxDtls%' OR (bi.bank_tx_code IS NOT NULL AND bi.bank_tx_code <> ''))";
} elseif ($search_source === 'csv') {
	$sqlWhere .= " AND UPPER(COALESCE(bi.record_type_origin, '')) = 'CSV'";
} elseif ($search_source === 'manual') {
	$sqlWhere .= " AND UPPER(COALESCE(bi.record_type_origin, '')) = 'MANUAL'";
} elseif ($search_source === 'from_statement') {
	$sqlWhere .= " AND UPPER(COALESCE(bi.record_type_origin, '')) = 'FROM_STATEMENT'";
}
if ($search_account > 0) {
	$sqlWhere .= " AND bi.id_account = ".((int) $search_account);
}
if (!empty($search_bdate_start)) {
	$sqlWhere .= " AND bi.bdate >= '".$db->escape(dol_print_date($search_bdate_start, '%Y-%m-%d'))."'";
}
if (!empty($search_bdate_end)) {
	$sqlWhere .= " AND bi.bdate <= '".$db->escape(dol_print_date($search_bdate_end, '%Y-%m-%d'))."'";
}
if (!empty($search_vdate_start)) {
	$sqlWhere .= " AND bi.vdate >= '".$db->escape(dol_print_date($search_vdate_start, '%Y-%m-%d'))."'";
}
if (!empty($search_vdate_end)) {
	$sqlWhere .= " AND bi.vdate <= '".$db->escape(dol_print_date($search_vdate_end, '%Y-%m-%d'))."'";
}
if ($search_label !== '') {
	$sqlWhere .= natural_search(array('bi.label', 'bi.note'), $search_label);
}
if ($search_counterparty !== '') {
	$sqlWhere .= natural_search(array('bi.counterparty_name', 'bi.counterparty_iban'), $search_counterparty);
}
if ($search_ref !== '') {
	$sqlWhere .= natural_search(array('bi.end_to_end_id', 'bi.acct_svcr_ref', 'bi.fitid', 'bi.check_number'), $search_ref);
}
if ($search_debit !== '') {
	$sqlWhere .= natural_search('bi.amount_debit', $search_debit, 1);
}
if ($search_credit !== '') {
	$sqlWhere .= natural_search('bi.amount_credit', $search_credit, 1);
}
if ($search_import_key !== '') {
	$sqlWhere .= natural_search('bi.import_key', $search_import_key);
}
if ($search_linked === '0') {
	$sqlWhere .= " AND bi.fk_bank_record_statement IS NULL";
} elseif ($search_linked === '1') {
	$sqlWhere .= " AND bi.fk_bank_record_statement IS NOT NULL";
}
if ($search_stmt_ref !== '') {
	$sqlWhere .= natural_search('br.ref', $search_stmt_ref);
}
if (isModEnabled('category') && !empty($search_category_array)) {
	$searchCatSqlList = array();
	$listofcatid = '';
	foreach ($search_category_array as $searchCatId) {
		if ((int) $searchCatId === -2) {
			$searchCatSqlList[] = "NOT EXISTS (SELECT ck.fk_bankimport FROM ".MAIN_DB_PREFIX."categorie_bankimport as ck WHERE bi.rowid = ck.fk_bankimport)";
		} elseif ((int) $searchCatId > 0) {
			if ($searchCategoryBankimportOperator == 0) {
				$searchCatSqlList[] = "EXISTS (SELECT ck.fk_bankimport FROM ".MAIN_DB_PREFIX."categorie_bankimport as ck WHERE bi.rowid = ck.fk_bankimport AND ck.fk_categorie = ".((int) $searchCatId).")";
			} else {
				$listofcatid .= ($listofcatid ? ', ' : '').((int) $searchCatId);
			}
		}
	}
	if ($listofcatid !== '') {
		$searchCatSqlList[] = "EXISTS (SELECT ck.fk_bankimport FROM ".MAIN_DB_PREFIX."categorie_bankimport as ck WHERE bi.rowid = ck.fk_bankimport AND ck.fk_categorie IN (".$db->sanitize($listofcatid)."))";
	}
	if (!empty($searchCatSqlList)) {
		$sqlWhere .= " AND (".implode($searchCategoryBankimportOperator == 1 ? ' OR ' : ' AND ', $searchCatSqlList).")";
	}
}

$sqlCount = "SELECT COUNT(bi.rowid) as total FROM ".MAIN_DB_PREFIX."bank_import as bi";
$sqlCount .= " LEFT JOIN ".MAIN_DB_PREFIX."bank_record as br ON br.rowid = bi.fk_bank_record_statement";
$sqlCount .= $sqlWhere;
$resCount = $db->query($sqlCount);
$nbtotalofrecords = 0;
if ($resCount && ($objCnt = $db->fetch_object($resCount))) {
	$nbtotalofrecords = (int) $objCnt->total;
	$db->free($resCount);
}

$sqlImp = "SELECT bi.rowid, bi.id_account, bi.fk_bank_record_import, bi.fk_bank_record_statement, bi.fitid, bi.end_to_end_id, bi.acct_svcr_ref, bi.check_number, ";
$sqlImp .= "bi.record_type, bi.record_type_origin, bi.bank_tx_code, bi.label, bi.note, bi.counterparty_name, bi.counterparty_iban, bi.bdate, bi.vdate, bi.date_scraped, bi.amount_debit, bi.amount_credit, bi.import_key, bi.datas, ";
$sqlImp .= "br.ref as stmt_ref ";
$sqlImp .= "FROM ".MAIN_DB_PREFIX."bank_import as bi ";
$sqlImp .= "LEFT JOIN ".MAIN_DB_PREFIX."bank_record as br ON br.rowid = bi.fk_bank_record_statement";
$sqlImp .= $sqlWhere;
$sqlImp .= $db->order($sortfield, $sortorder);
if ($sortfield !== 'bi.rowid') {
	$sqlImp .= ", bi.rowid ".$sortorder;
}
$sqlImp .= $db->plimit($limit + 1, $offset);

$resImp = $db->query($sqlImp);
if (!$resImp) {
	dol_print_error($db);
	exit;
}
$num = $db->num_rows($resImp);

$param = '&mainmenu=accountancy';
if ($mode !== '') {
	$param .= '&mode='.urlencode($mode);
}
if ($contextpage != 'ezcomptabankimportlist') {
	$param .= '&contextpage='.urlencode($contextpage);
}
if ($search_rowid !== '') {
	$param .= '&search_rowid='.urlencode($search_rowid);
}
if ($search_source !== '') {
	$param .= '&search_source='.urlencode($search_source);
}
if ($search_account > 0) {
	$param .= '&search_account='.((int) $search_account);
}
if (!empty($search_bdate_start)) {
	$param .= '&search_bdate_startday='.dol_print_date($search_bdate_start, '%d');
	$param .= '&search_bdate_startmonth='.dol_print_date($search_bdate_start, '%m');
	$param .= '&search_bdate_startyear='.dol_print_date($search_bdate_start, '%Y');
}
if (!empty($search_bdate_end)) {
	$param .= '&search_bdate_endday='.dol_print_date($search_bdate_end, '%d');
	$param .= '&search_bdate_endmonth='.dol_print_date($search_bdate_end, '%m');
	$param .= '&search_bdate_endyear='.dol_print_date($search_bdate_end, '%Y');
}
if (!empty($search_vdate_start)) {
	$param .= '&search_vdate_startday='.dol_print_date($search_vdate_start, '%d');
	$param .= '&search_vdate_startmonth='.dol_print_date($search_vdate_start, '%m');
	$param .= '&search_vdate_startyear='.dol_print_date($search_vdate_start, '%Y');
}
if (!empty($search_vdate_end)) {
	$param .= '&search_vdate_endday='.dol_print_date($search_vdate_end, '%d');
	$param .= '&search_vdate_endmonth='.dol_print_date($search_vdate_end, '%m');
	$param .= '&search_vdate_endyear='.dol_print_date($search_vdate_end, '%Y');
}
if ($search_label !== '') {
	$param .= '&search_label='.urlencode($search_label);
}
if ($search_counterparty !== '') {
	$param .= '&search_counterparty='.urlencode($search_counterparty);
}
if ($search_ref !== '') {
	$param .= '&search_ref='.urlencode($search_ref);
}
if ($search_debit !== '') {
	$param .= '&search_debit='.urlencode($search_debit);
}
if ($search_credit !== '') {
	$param .= '&search_credit='.urlencode($search_credit);
}
if ($search_import_key !== '') {
	$param .= '&search_import_key='.urlencode($search_import_key);
}
if ($search_linked !== '') {
	$param .= '&search_linked='.urlencode($search_linked);
}
if ($search_stmt_ref !== '') {
	$param .= '&search_stmt_ref='.urlencode($search_stmt_ref);
}
if (!empty($search_category_array)) {
	foreach ($search_category_array as $tmpcat) {
		$param .= '&search_category_bankimport_list[]='.urlencode((string) $tmpcat);
	}
	if ($searchCategoryBankimportOperator > 0) {
		$param .= '&search_category_bankimport_operator='.((int) $searchCategoryBankimportOperator);
	}
}

$arrayofselected = is_array($toselect) ? $toselect : array();
$arrayofmassactions = array();
if (isModEnabled('category') && $can_write) {
	$arrayofmassactions['preaffecttag'] = img_picto('', 'category', 'class="pictofixedwidth"').$langs->trans("AffectTag");
}
if ($can_delete) {
	$arrayofmassactions['predelete'] = img_picto('', 'delete', 'class="pictofixedwidth"').$langs->trans("Delete");
}
if (in_array($massaction, array('presend', 'predelete', 'preaffecttag'))) {
	$arrayofmassactions = array();
}
$massactionbutton = $form->selectMassAction('', $arrayofmassactions);

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage, (string) $conf->main_checkbox_left_column);
if ($massactionbutton) {
	$selectedfields .= $form->showCheckAddButtons('checkforselect', 1);
}

print '<br>';
print '<form method="POST" id="searchFormList" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" id="ezc_list_action" value="list">';
print '<input type="hidden" name="mode" value="'.dol_escape_htmltag($mode).'">';
print '<input type="hidden" name="sortfield" value="'.dol_escape_htmltag($sortfield).'">';
print '<input type="hidden" name="sortorder" value="'.dol_escape_htmltag($sortorder).'">';
print '<input type="hidden" name="page" value="'.((int) $page).'">';
print '<input type="hidden" name="limit" value="'.((int) $limit).'">';
print '<input type="hidden" name="contextpage" value="'.dol_escape_htmltag($contextpage).'">';

$newlistbutton = '';
if ($can_write) {
	if ($mode === 'list') {
		$newlistbutton .= dolGetButtonTitle($langs->trans('NewBankImportLinesMenu'), '', 'fa fa-file-import', $_SERVER["PHP_SELF"].'?mainmenu=accountancy&mode=upload', '', 1);
		$newlistbutton .= dolGetButtonTitleSeparator();
	}
	$newlistbutton .= dolGetButtonTitle($langs->trans('AddBankImportLine'), '', 'fa fa-plus-circle', $_SERVER["PHP_SELF"].'?action=createline&token='.newToken().$param, '', 1);
}

print_barre_liste($langs->trans("BankImportListMenu"), $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, 'fa-table', 0, $newlistbutton, '', $limit, 0, 0, 1);

$objecttmp = new BankRecordLine($db);
include DOL_DOCUMENT_ROOT.'/core/tpl/massactions_pre.tpl.php';

$moreforfilter = '';
if (empty($arrayfields['categories']['checked']) && isModEnabled('category') && $user->hasRight('categorie', 'lire')) {
	$formcategory = new FormCategory($db);
	$moreforfilter .= $formcategory->getFilterBox('bankimport', $search_category_array, 'minwidth200imp minwidth200 widthcentpercentminusx', -1, 1, 1, $langs->transnoentitiesnoconv("Categories"));
}
if (!empty($moreforfilter)) {
	print '<div class="liste_titre liste_titre_bydiv centpercent">';
	print $moreforfilter;
	print '</div>';
}

print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal liste">'."\n";
print '<thead>';

// Filter Row
print '<tr class="liste_titre_filter">';
if (!empty($conf->main_checkbox_left_column)) {
	print '<td class="liste_titre center maxwidthsearch actioncolumn nowrap" id="action_column_left">';
	print $form->showFilterButtons('left');
	print '</td>';
}
if (!empty($arrayfields['bi.rowid']['checked'])) {
	print '<td class="liste_titre center"><input type="text" class="flat maxwidth50 center" name="search_rowid" value="'.dol_escape_htmltag($search_rowid).'"></td>';
}
if (!empty($arrayfields['origin']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_source" class="flat maxwidth125">';
	print '<option value="">&nbsp;</option>';
	print '<option value="ofx"'.($search_source === 'ofx' ? ' selected' : '').'>'.$langs->trans("OriginImportOfx").'</option>';
	print '<option value="camt053"'.($search_source === 'camt053' ? ' selected' : '').'>'.$langs->trans("OriginImportCamt053").'</option>';
	print '<option value="csv"'.($search_source === 'csv' ? ' selected' : '').'>'.$langs->trans("OriginImportCsv").'</option>';
	print '<option value="manual"'.($search_source === 'manual' ? ' selected' : '').'>'.$langs->trans("OriginImportManual").'</option>';
	print '<option value="from_statement"'.($search_source === 'from_statement' ? ' selected' : '').'>'.$langs->trans("OriginImportFromStatement").'</option>';
	print '</select>';
	print '</td>';
}
if (!empty($arrayfields['bi.id_account']['checked'])) {
	print '<td class="liste_titre">';
	print '<select name="search_account" class="flat maxwidth150">';
	print '<option value="0">&nbsp;</option>';
	foreach ($reconcilable_accounts as $accId => $acc) {
		print '<option value="'.$accId.'"'.($accId == $search_account ? ' selected' : '').'>'.dol_escape_htmltag($acc->display_name).'</option>';
	}
	print '</select>';
	print '</td>';
}
if (!empty($arrayfields['bi.bdate']['checked'])) {
	print '<td class="liste_titre nowrap">';
	print '<div class="nowrap">'.$form->selectDate($search_bdate_start ? $search_bdate_start : '', 'search_bdate_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From')).'</div>';
	print '<div class="nowrap">'.$form->selectDate($search_bdate_end ? $search_bdate_end : '', 'search_bdate_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to')).'</div>';
	print '</td>';
}
if (!empty($arrayfields['bi.vdate']['checked'])) {
	print '<td class="liste_titre nowrap">';
	print '<div class="nowrap">'.$form->selectDate($search_vdate_start ? $search_vdate_start : '', 'search_vdate_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From')).'</div>';
	print '<div class="nowrap">'.$form->selectDate($search_vdate_end ? $search_vdate_end : '', 'search_vdate_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to')).'</div>';
	print '</td>';
}
if (!empty($arrayfields['bi.label']['checked'])) {
	print '<td class="liste_titre"><input type="text" class="flat maxwidth150" name="search_label" value="'.dol_escape_htmltag($search_label).'"></td>';
}
if (!empty($arrayfields['bi.counterparty_name']['checked'])) {
	print '<td class="liste_titre"><input type="text" class="flat maxwidth125" name="search_counterparty" value="'.dol_escape_htmltag($search_counterparty).'"></td>';
}
if (!empty($arrayfields['ref_iso']['checked'])) {
	print '<td class="liste_titre"><input type="text" class="flat maxwidth100" name="search_ref" value="'.dol_escape_htmltag($search_ref).'"></td>';
}
if (!empty($arrayfields['bi.amount_debit']['checked'])) {
	print '<td class="liste_titre right"><input type="text" class="flat maxwidth75 right" name="search_debit" value="'.dol_escape_htmltag($search_debit).'"></td>';
}
if (!empty($arrayfields['bi.amount_credit']['checked'])) {
	print '<td class="liste_titre right"><input type="text" class="flat maxwidth75 right" name="search_credit" value="'.dol_escape_htmltag($search_credit).'"></td>';
}
if (!empty($arrayfields['bi.import_key']['checked'])) {
	print '<td class="liste_titre center"><input type="text" class="flat maxwidth100 center" name="search_import_key" value="'.dol_escape_htmltag($search_import_key).'"></td>';
}
if (!empty($arrayfields['categories']['checked'])) {
	print '<td class="liste_titre">';
	if (isModEnabled('category') && $user->hasRight('categorie', 'lire')) {
		$categoryArray = $form->select_all_categories('bankimport', '', '', 64, 0, 2);
		$categoryArray[-2] = '- '.$langs->trans('NotCategorized').' -';
		print Form::multiselectarray('search_category_bankimport_list', $categoryArray, array_map('strval', $search_category_array), 0, 0, 'minwidth150 maxwidth200 widthcentpercentminusx', 0, 0, '', '', $langs->transnoentitiesnoconv("Categories"));
	}
	print '</td>';
}
if (!empty($arrayfields['bi.fk_bank_record_statement']['checked'])) {
	print '<td class="liste_titre center nowrap">';
	print '<select name="search_linked" class="flat maxwidth125 marginrightonly">';
	print '<option value="">&nbsp;</option>';
	print '<option value="0"'.($search_linked === '0' ? ' selected' : '').'>'.$langs->trans("PendingLinkToStatement").'</option>';
	print '<option value="1"'.($search_linked === '1' ? ' selected' : '').'>'.$langs->trans("LinkedToStatement").'</option>';
	print '</select>';
	print '<input type="text" class="flat maxwidth75" name="search_stmt_ref" placeholder="'.$langs->trans("Ref").'" value="'.dol_escape_htmltag($search_stmt_ref).'">';
	print '</td>';
}
if (empty($conf->main_checkbox_left_column)) {
	print '<td class="liste_titre center maxwidthsearch actioncolumn nowrap" id="action_column_right">';
	print $form->showFilterButtons();
	print '</td>';
}
print '</tr>'."\n";

// Column Headers
print '<tr class="liste_titre">';
if (!empty($conf->main_checkbox_left_column)) {
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
}
if (!empty($arrayfields['bi.rowid']['checked'])) {
	print_liste_field_titre($arrayfields['bi.rowid']['label'], $_SERVER["PHP_SELF"], 'bi.rowid', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['origin']['checked'])) {
	print_liste_field_titre($arrayfields['origin']['label'], $_SERVER["PHP_SELF"], '', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.id_account']['checked'])) {
	print_liste_field_titre($arrayfields['bi.id_account']['label'], $_SERVER["PHP_SELF"], 'bi.id_account', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.bdate']['checked'])) {
	print_liste_field_titre($arrayfields['bi.bdate']['label'], $_SERVER["PHP_SELF"], 'bi.bdate', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.vdate']['checked'])) {
	print_liste_field_titre($arrayfields['bi.vdate']['label'], $_SERVER["PHP_SELF"], 'bi.vdate', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.label']['checked'])) {
	print_liste_field_titre($arrayfields['bi.label']['label'], $_SERVER["PHP_SELF"], 'bi.label', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.counterparty_name']['checked'])) {
	print_liste_field_titre($arrayfields['bi.counterparty_name']['label'], $_SERVER["PHP_SELF"], 'bi.counterparty_name', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['ref_iso']['checked'])) {
	print_liste_field_titre($arrayfields['ref_iso']['label'], $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.amount_debit']['checked'])) {
	print_liste_field_titre($arrayfields['bi.amount_debit']['label'], $_SERVER["PHP_SELF"], 'bi.amount_debit', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.amount_credit']['checked'])) {
	print_liste_field_titre($arrayfields['bi.amount_credit']['label'], $_SERVER["PHP_SELF"], 'bi.amount_credit', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.import_key']['checked'])) {
	print_liste_field_titre($arrayfields['bi.import_key']['label'], $_SERVER["PHP_SELF"], 'bi.import_key', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['categories']['checked'])) {
	print_liste_field_titre($arrayfields['categories']['label'], $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['bi.fk_bank_record_statement']['checked'])) {
	print_liste_field_titre($arrayfields['bi.fk_bank_record_statement']['label'], $_SERVER["PHP_SELF"], 'br.ref', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (empty($conf->main_checkbox_left_column)) {
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
}
print '</tr></thead>'."\n";
print '<tbody>';

// Inline add-line row (triggered by the standard + button in print_barre_liste)
if ($action == 'createline' && $can_write) {
	$defaultAddAcc = ($search_account > 0) ? $search_account : (!empty($reconcilable_accounts) ? (int) array_key_first($reconcilable_accounts) : 0);
	$defaultAddDate = dol_now();
	print '<tr class="oddeven liste_titre_create">';
	if (!empty($conf->main_checkbox_left_column)) {
		print '<td class="center nowrap">';
		print '<button type="submit" class="button button-add button-small" onclick="document.getElementById(\'ezc_list_action\').value=\'addline\';">'.$langs->trans("Add").'</button> ';
		print '<a class="button button-cancel button-small" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy'.$param.'">'.$langs->trans("Cancel").'</a>';
		print '</td>';
	}
	if (!empty($arrayfields['bi.rowid']['checked'])) {
		print '<td class="center opacitymedium">&mdash;</td>';
	}
	if (!empty($arrayfields['origin']['checked'])) {
		print '<td class="center nowrap"><span class="badge badge-info font-small"><span class="fas fa-pencil-alt paddingright"></span>'.$langs->trans("OriginImportManual").'</span></td>';
	}
	if (!empty($arrayfields['bi.id_account']['checked'])) {
		print '<td><select name="add_fk_bank" class="flat maxwidth150">';
		foreach ($reconcilable_accounts as $accId => $acc) {
			print '<option value="'.$accId.'"'.($accId == $defaultAddAcc ? ' selected' : '').'>'.dol_escape_htmltag($acc->display_name).'</option>';
		}
		print '</select></td>';
	}
	if (!empty($arrayfields['bi.bdate']['checked'])) {
		print '<td class="nowrap">'.$form->selectDate($defaultAddDate, 'add_bdate', 0, 0, 0, '', 1, 0).'</td>';
	}
	if (!empty($arrayfields['bi.vdate']['checked'])) {
		print '<td class="nowrap">'.$form->selectDate($defaultAddDate, 'add_vdate', 0, 0, 0, '', 1, 0).'</td>';
	}
	if (!empty($arrayfields['bi.label']['checked'])) {
		print '<td><input type="text" name="add_label" class="flat centpercent" placeholder="'.$langs->trans("Label").'" value="'.dol_escape_htmltag((string) GETPOST('add_label', 'alphanohtml')).'"></td>';
	}
	if (!empty($arrayfields['bi.counterparty_name']['checked'])) {
		print '<td><input type="text" name="add_counterparty" class="flat maxwidth125" placeholder="'.$langs->trans("Counterparty").'" value="'.dol_escape_htmltag((string) GETPOST('add_counterparty', 'alphanohtml')).'"></td>';
	}
	if (!empty($arrayfields['ref_iso']['checked'])) {
		print '<td><input type="text" name="add_ref" class="flat maxwidth100" placeholder="FITID / E2E" value="'.dol_escape_htmltag((string) GETPOST('add_ref', 'alphanohtml')).'"></td>';
	}
	if (!empty($arrayfields['bi.amount_debit']['checked'])) {
		print '<td class="right"><input type="text" name="add_debit" class="flat width75 right" placeholder="0.00" value="'.dol_escape_htmltag((string) GETPOST('add_debit', 'alpha')).'"></td>';
	}
	if (!empty($arrayfields['bi.amount_credit']['checked'])) {
		print '<td class="right"><input type="text" name="add_credit" class="flat width75 right" placeholder="0.00" value="'.dol_escape_htmltag((string) GETPOST('add_credit', 'alpha')).'"></td>';
	}
	if (!empty($arrayfields['bi.import_key']['checked'])) {
		print '<td class="center opacitymedium">&mdash;</td>';
	}
	if (!empty($arrayfields['categories']['checked'])) {
		print '<td class="tdoverflowmax250">';
		if (isModEnabled('category')) {
			print $form->selectCategories('bankimport', 'add_categories', null);
		}
		print '</td>';
	}
	if (!empty($arrayfields['bi.fk_bank_record_statement']['checked'])) {
		print '<td class="center opacitymedium">&mdash;</td>';
	}
	if (empty($conf->main_checkbox_left_column)) {
		print '<td class="center nowrap">';
		print '<button type="submit" class="button button-add button-small" onclick="document.getElementById(\'ezc_list_action\').value=\'addline\';">'.$langs->trans("Add").'</button> ';
		print '<a class="button button-cancel button-small" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy'.$param.'">'.$langs->trans("Cancel").'</a>';
		print '</td>';
	}
	print '</tr>';
}

$totalDebitPage = 0.0;
$totalCreditPage = 0.0;
$nbVisibleCols = 1;
foreach ($arrayfields as $fieldInfo) {
	if (!empty($fieldInfo['checked'])) {
		$nbVisibleCols++;
	}
}

$i = 0;
while ($i < min($num, $limit)) {
	$imp = $db->fetch_object($resImp);
	if (!$imp) {
		break;
	}
	$refDisp = !empty($imp->end_to_end_id) ? $imp->end_to_end_id : (!empty($imp->acct_svcr_ref) ? $imp->acct_svcr_ref : (!empty($imp->fitid) ? $imp->fitid : (!empty($imp->check_number) ? $imp->check_number : '')));
	$deb = (float) $imp->amount_debit;
	$crd = (float) $imp->amount_credit;
	$totalDebitPage += $deb;
	$totalCreditPage += $crd;
	$accLabel = isset($reconcilable_accounts[(int) $imp->id_account]) ? $reconcilable_accounts[(int) $imp->id_account]->display_name : '#'.$imp->id_account;

	print '<tr data-rowid="'.((int) $imp->rowid).'" class="oddeven row-with-select">';
	if (!empty($conf->main_checkbox_left_column)) {
		print '<td class="nowrap center">';
		if ($massactionbutton || $massaction) {
			$selected = in_array((int) $imp->rowid, $arrayofselected) ? 1 : 0;
			print '<input id="cb'.((int) $imp->rowid).'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.((int) $imp->rowid).'"'.($selected ? ' checked="checked"' : '').'>';
		}
		print '</td>';
	}
	if (!empty($arrayfields['bi.rowid']['checked'])) {
		print '<td class="center font-small opacitymedium">'.((int) $imp->rowid).'</td>';
	}
	if (!empty($arrayfields['origin']['checked'])) {
		print '<td class="center nowrap">'.ezcomptaGetBankLineOriginBadgeHtml($imp, $langs).'</td>';
	}
	if (!empty($arrayfields['bi.id_account']['checked'])) {
		print '<td class="tdoverflowmax150" title="'.dol_escape_htmltag($accLabel).'">'.dol_escape_htmltag($accLabel).'</td>';
	}
	if (!empty($arrayfields['bi.bdate']['checked'])) {
		print '<td class="nowrap">'.dol_print_date($db->jdate($imp->bdate), 'day').'</td>';
	}
	if (!empty($arrayfields['bi.vdate']['checked'])) {
		print '<td class="nowrap opacitymedium">'.dol_print_date($db->jdate($imp->vdate), 'day').'</td>';
	}
	if (!empty($arrayfields['bi.label']['checked'])) {
		print '<td><b>'.dol_escape_htmltag((string) $imp->label).'</b>';
		if (!empty($imp->note) && $imp->note != $imp->label) {
			print '<div class="font-small opacitymedium">'.dol_escape_htmltag((string) dol_trunc((string) $imp->note, 100)).'</div>';
		}
		print '</td>';
	}
	if (!empty($arrayfields['bi.counterparty_name']['checked'])) {
		print '<td class="tdoverflowmax150">'.(!empty($imp->counterparty_name) ? dol_escape_htmltag((string) $imp->counterparty_name) : '<span class="opacitymedium">&mdash;</span>').'</td>';
	}
	if (!empty($arrayfields['ref_iso']['checked'])) {
		print '<td class="nowrap">';
		if ($refDisp !== '') {
			print '<span class="badge badge-secondary font-small"><span class="fas fa-fingerprint paddingright"></span>'.dol_escape_htmltag((string) $refDisp).'</span>';
		} else {
			print '<span class="opacitymedium">&mdash;</span>';
		}
		print '</td>';
	}
	if (!empty($arrayfields['bi.amount_debit']['checked'])) {
		print '<td class="right nowrap color-danger">'.($deb > 0 ? price($deb) : '').'</td>';
	}
	if (!empty($arrayfields['bi.amount_credit']['checked'])) {
		print '<td class="right nowrap color-success">'.($crd > 0 ? price($crd) : '').'</td>';
	}
	if (!empty($arrayfields['bi.import_key']['checked'])) {
		print '<td class="center font-small opacitymedium nowrap">'.(!empty($imp->import_key) ? dol_escape_htmltag((string) $imp->import_key) : '&mdash;').'</td>';
	}
	if (!empty($arrayfields['categories']['checked'])) {
		print '<td class="tdoverflowmax250">';
		if (isModEnabled('category')) {
			if ($action == 'edittags' && $can_write && $lineid == (int) $imp->rowid) {
				$lineTmpObj = new BankRecordLine($db);
				$lineTmpObj->id = (int) $imp->rowid;
				print $form->selectCategories('bankimport', 'line_categories', $lineTmpObj);
				print ' <button type="submit" class="button button-save button-small" onclick="document.getElementById(\'ezc_list_action\').value=\'updatetags\';" formaction="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&lineid='.((int) $imp->rowid).'">'.$langs->trans("Save").'</button>';
				print ' <a class="button button-cancel button-small" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy'.$param.'">'.$langs->trans("Cancel").'</a>';
			} else {
				print $form->showCategories((int) $imp->rowid, 'bankimport', 1);
				if ($can_write) {
					print ' <a class="editfielda" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&action=edittags&lineid='.((int) $imp->rowid).'&token='.newToken().$param.'" title="'.dol_escape_htmltag($langs->trans("Edit")).'">'.img_picto($langs->trans("Edit"), 'edit').'</a>';
				}
			}
		}
		print '</td>';
	}
	if (!empty($arrayfields['bi.fk_bank_record_statement']['checked'])) {
		print '<td class="center nowrap">';
		if (!empty($imp->fk_bank_record_statement)) {
			$stmtUrl = dol_buildpath('/ezcompta/bankstatement_card.php', 1).'?mainmenu=accountancy&id='.((int) $imp->fk_bank_record_statement);
			print '<a href="'.$stmtUrl.'" class="badge badge-info">'.dol_escape_htmltag(!empty($imp->stmt_ref) ? (string) $imp->stmt_ref : '#'.$imp->fk_bank_record_statement).'</a>';
		} else {
			print '<span class="badge badge-warning opacitymedium">'.$langs->trans("PendingLinkToStatement").'</span>';
		}
		print '</td>';
	}
	if (empty($conf->main_checkbox_left_column)) {
		print '<td class="nowrap center">';
		if ($massactionbutton || $massaction) {
			$selected = in_array((int) $imp->rowid, $arrayofselected) ? 1 : 0;
			print '<input id="cb'.((int) $imp->rowid).'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.((int) $imp->rowid).'"'.($selected ? ' checked="checked"' : '').'>';
		}
		print '</td>';
	}
	print '</tr>';
	$i++;
}
$db->free($resImp);

if ($i == 0) {
	print '<tr><td colspan="'.$nbVisibleCols.'" class="center opacitymedium">'.$langs->trans("NoRecordFound").'</td></tr>';
} else {
	print '<tr class="liste_total">';
	if (!empty($conf->main_checkbox_left_column)) {
		print '<td class="liste_total"></td>';
	}
	foreach ($arrayfields as $fieldKey => $fieldInfo) {
		if (empty($fieldInfo['checked'])) {
			continue;
		}
		if ($fieldKey === 'bi.rowid') {
			print '<td class="liste_total bold">'.$langs->trans("Total").'</td>';
		} elseif ($fieldKey === 'bi.amount_debit') {
			print '<td class="liste_total right bold color-danger nowrap">- '.price($totalDebitPage).'</td>';
		} elseif ($fieldKey === 'bi.amount_credit') {
			print '<td class="liste_total right bold color-success nowrap">+ '.price($totalCreditPage).'</td>';
		} else {
			print '<td class="liste_total"></td>';
		}
	}
	if (empty($conf->main_checkbox_left_column)) {
		print '<td class="liste_total"></td>';
	}
	print '</tr>';
}

print '</tbody>';
print '</table>';
print '</div>';
print '</form>';

llxFooter();
$db->close();
