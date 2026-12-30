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
 * \file        bankstatement_control.php
 * \ingroup     ezcompta
 * \brief       Control table comparing locked bank statement lines (legal baseline) vs bank imports & Dolibarr reconciliation
 */

// Load Dolibarr environment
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
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/ezcompta/class/bankrecord.class.php');
dol_include_once('/ezcompta/class/bankrecordline.class.php');
dol_include_once('/ezcompta/lib/ezcompta_bankstatement.lib.php');

// Security check
if (!$user->hasRight('ezcompta', 'bankrecord', 'read')) {
	accessforbidden();
}

$langs->loadLangs(array("banks", "bills", "companies", "compta", "ezcompta@ezcompta", "other"));

$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$lineid = GETPOSTINT('lineid');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'ezcomptabankcontrollist';

$can_validate_control = ($user->hasRight('ezcompta', 'bankrecord', 'write') || $user->hasRight('ezcompta', 'bankrecord', 'validate'));

$search_rowid = GETPOST('search_rowid', 'alpha');
$search_source = GETPOST('search_source', 'aZ09');
$search_account = GETPOSTINT('search_account');
$search_date_start = GETPOSTDATE('search_date_start', '', 'tzuserrel');
$search_date_end = GETPOSTDATE('search_date_end', '', 'tzuserrel');
$search_label = GETPOST('search_label', 'alpha');
$search_ref = GETPOST('search_ref', 'alpha');
$search_amt_stmt = GETPOST('search_amt_stmt', 'alpha');
$search_match = GETPOST('search_match', 'aZ09');
$search_piece = GETPOST('search_piece', 'aZ09');
$search_reconcil = GETPOST('search_reconcil', 'aZ09');
$search_stmt_ref = GETPOST('search_stmt_ref', 'alpha');

$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTINT('page');
if (empty($page) || $page == -1) {
	$page = 0;
}
$offset = $limit * $page;
if (empty($sortfield)) {
	$sortfield = 'bdate';
}
if (empty($sortorder) || !in_array(dol_strtoupper($sortorder), array('ASC', 'DESC'), true)) {
	$sortorder = 'DESC';
} else {
	$sortorder = dol_strtoupper($sortorder);
}

$arrayfields = array(
	'rowid'       => array('label' => $langs->trans("LineId"), 'checked' => '1', 'position' => 10),
	'origin'      => array('label' => $langs->trans("Origin"), 'checked' => '1', 'position' => 20),
	'id_account'  => array('label' => $langs->trans("BankAccount"), 'checked' => '1', 'position' => 30),
	'bdate'       => array('label' => $langs->trans("Date"), 'checked' => '1', 'position' => 40),
	'label'       => array('label' => $langs->trans("Label"), 'checked' => '1', 'position' => 50),
	'ref'         => array('label' => $langs->trans("Ref"), 'checked' => '1', 'position' => 60),
	'amt_stmt'    => array('label' => $langs->trans("StatementAmount"), 'checked' => '1', 'position' => 70),
	'amt_imp'     => array('label' => $langs->trans("ImportAmount"), 'checked' => '1', 'position' => 80),
	'equality'    => array('label' => $langs->trans("EqualityCheck"), 'checked' => '1', 'position' => 90),
	'piece'       => array('label' => $langs->trans("PieceStatus"), 'checked' => '1', 'position' => 100),
	'reconcil'    => array('label' => $langs->trans("ReconciliationStatus"), 'checked' => '1', 'position' => 110),
);
$arrayfields = dol_sort_array($arrayfields, 'position');

$form = new Form($db);
$object = new BankRecord($db);
include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';

// Purge search criteria
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	$search_rowid = '';
	$search_source = '';
	$search_account = 0;
	$search_date_start = null;
	$search_date_end = null;
	$search_label = '';
	$search_ref = '';
	$search_amt_stmt = '';
	$search_match = '';
	$search_piece = '';
	$search_reconcil = '';
	$search_stmt_ref = '';
}

$reconcilable_accounts = ezcomptaLoadReconcilableAccounts($db);

$controlData = ezcomptaBuildLockedControlRows($db, $langs, array(
	'search_account' => $search_account,
	'search_stmt_ref' => $search_stmt_ref,
	'search_date_start' => $search_date_start,
	'search_date_end' => $search_date_end,
));
$allRows = $controlData['rows'];
$summary = $controlData['summary'];

// Index all rows by rowid for mass or single equality validation
$rowsById = array();
foreach ($allRows as $rObj) {
	$rowsById[(int) $rObj->rowid] = $rObj;
}

// Mass or single manual validation of equality (statement vs import)
if ($can_validate_control && ($massaction === 'validate_equality' || ($action === 'validate_single_equality' && $lineid > 0))) {
	$targetIds = ($action === 'validate_single_equality') ? array($lineid) : (is_array($toselect) ? array_unique(array_map('intval', $toselect)) : array());
	$targetIds = array_filter($targetIds, function ($v) {
		return $v > 0;
	});
	if (empty($targetIds)) {
		setEventMessages($langs->trans("NoRecordSelected"), null, 'warnings');
	} else {
		$itemsToSave = array();
		$skipped = 0;
		foreach ($targetIds as $tid) {
			if (isset($rowsById[$tid]) && $rowsById[$tid]->imp_id > 0 && $rowsById[$tid]->match_status === 'equal') {
				$itemsToSave[] = array(
					'stmt_id' => $tid,
					'imp_id' => (int) $rowsById[$tid]->imp_id,
					'score' => (int) $rowsById[$tid]->confidence_score,
					'rule' => (string) $rowsById[$tid]->match_rule,
				);
			} else {
				$skipped++;
			}
		}
		if (!empty($itemsToSave)) {
			$resSave = ezcomptaSaveControlEqualityValidation($db, $user, $itemsToSave);
			if ($resSave >= 0) {
				setEventMessages($langs->trans("EqualityValidatedCount", (string) $resSave), null, 'mesgs');
			} else {
				setEventMessages($db->lasterror(), null, 'errors');
			}
		}
		if ($skipped > 0) {
			setEventMessages($langs->trans("EqualityValidationSkipped", (string) $skipped), null, 'warnings');
		}
		header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&page=".((int) $page));
		exit;
	}
	$massaction = '';
} elseif ($can_validate_control && ($massaction === 'unvalidate_equality' || ($action === 'unvalidate_single_equality' && $lineid > 0))) {
	$targetIds = ($action === 'unvalidate_single_equality') ? array($lineid) : (is_array($toselect) ? array_unique(array_map('intval', $toselect)) : array());
	$targetIds = array_filter($targetIds, function ($v) {
		return $v > 0;
	});
	if (empty($targetIds)) {
		setEventMessages($langs->trans("NoRecordSelected"), null, 'warnings');
	} else {
		$resDelCtrl = ezcomptaRemoveControlEqualityValidation($db, $targetIds);
		if ($resDelCtrl >= 0) {
			setEventMessages($langs->trans("EqualityUnvalidatedCount", (string) $resDelCtrl), null, 'mesgs');
			header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&page=".((int) $page));
			exit;
		} else {
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
	$massaction = '';
} elseif ($can_validate_control && ($massaction === 'create_import_from_statement' || ($action === 'create_single_import_from_statement' && $lineid > 0))) {
	$targetIds = ($action === 'create_single_import_from_statement') ? array($lineid) : (is_array($toselect) ? array_unique(array_map('intval', $toselect)) : array());
	$targetIds = array_filter($targetIds, function ($v) {
		return $v > 0;
	});
	if (empty($targetIds)) {
		setEventMessages($langs->trans("NoRecordSelected"), null, 'warnings');
	} else {
		$idsToCreate = array();
		$skipped = 0;
		foreach ($targetIds as $tid) {
			if (isset($rowsById[$tid]) && $rowsById[$tid]->match_status === 'missing' && (int) $rowsById[$tid]->imp_id === 0) {
				$idsToCreate[] = $tid;
			} else {
				$skipped++;
			}
		}
		if (!empty($idsToCreate)) {
			$createdCount = ezcomptaCreateImportsFromLockedStatements($db, $user, $idsToCreate);
			if ($createdCount >= 0) {
				setEventMessages($langs->trans("ImportsCreatedFromStatementCount", (string) $createdCount), null, 'mesgs');
			} else {
				setEventMessages($db->lasterror(), null, 'errors');
			}
		}
		if ($skipped > 0) {
			setEventMessages($langs->trans("ImportsCreatedFromStatementSkipped", (string) $skipped), null, 'warnings');
		}
		header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&page=".((int) $page));
		exit;
	}
	$massaction = '';
}

// Filter matched rows in PHP according to column filters
$filteredRows = array();
foreach ($allRows as $row) {
	if ($search_rowid !== '' && strpos((string) $row->rowid, trim($search_rowid)) === false && ($row->imp_id <= 0 || strpos((string) $row->imp_id, trim($search_rowid)) === false)) {
		continue;
	}
	if ($search_source !== '') {
		$stmtCode = isset($row->origin_info['code']) ? dol_strtolower((string) $row->origin_info['code']) : '';
		$impCode = ($row->imp_origin_info && isset($row->imp_origin_info['code'])) ? dol_strtolower((string) $row->imp_origin_info['code']) : '';
		if ($stmtCode !== $search_source && $impCode !== $search_source) {
			continue;
		}
	}
	if ($search_label !== '') {
		$needle = dol_strtolower(trim($search_label));
		$hay = dol_strtolower($row->label.' '.$row->imp_label.' '.$row->company_label);
		if (strpos($hay, $needle) === false) {
			continue;
		}
	}
	if ($search_ref !== '') {
		$needleRef = dol_strtolower(trim($search_ref));
		$hayRef = dol_strtolower($row->stmt_ref.' '.$row->iso_ref.' '.$row->imp_iso_ref);
		if (strpos($hayRef, $needleRef) === false) {
			continue;
		}
	}
	if ($search_amt_stmt !== '') {
		$targetAmt = abs((float) price2num(str_replace(',', '.', $search_amt_stmt)));
		if (abs(abs($row->amt_stmt) - $targetAmt) >= 0.01) {
			continue;
		}
	}
	if ($search_match !== '') {
		if ($search_match === 'validated') {
			if (!$row->control_validated) {
				continue;
			}
		} elseif ($search_match === 'to_validate') {
			if ($row->control_validated || $row->match_status !== 'equal') {
				continue;
			}
		} elseif ($row->match_status !== $search_match) {
			continue;
		}
	}
	if ($search_piece !== '') {
		$hasPieces = !empty($row->pieces);
		if ($search_piece === 'has_piece' && !$hasPieces) {
			continue;
		}
		if ($search_piece === 'no_piece' && $hasPieces) {
			continue;
		}
		if ($search_piece === 'paid') {
			$anyPaid = false;
			foreach ($row->pieces as $p) {
				if ($p['status_css'] === 'badge-status4') {
					$anyPaid = true;
					break;
				}
			}
			if (!$anyPaid) {
				continue;
			}
		}
		if ($search_piece === 'unpaid') {
			$anyUnpaid = false;
			foreach ($row->pieces as $p) {
				if ($p['status_css'] !== 'badge-status4') {
					$anyUnpaid = true;
					break;
				}
			}
			if (!$anyUnpaid) {
				continue;
			}
		}
	}
	if ($search_reconcil !== '' && $row->reconcil_status !== $search_reconcil) {
		continue;
	}
	$filteredRows[] = $row;
}

// Sort filtered rows
usort($filteredRows, function ($a, $b) use ($sortfield, $sortorder) {
	$dir = ($sortorder === 'ASC') ? 1 : -1;
	$cmp = 0;
	if ($sortfield === 'rowid') {
		$cmp = $a->rowid <=> $b->rowid;
	} elseif ($sortfield === 'id_account') {
		$cmp = $a->id_account <=> $b->id_account;
	} elseif ($sortfield === 'label') {
		$cmp = strcasecmp($a->label, $b->label);
	} elseif ($sortfield === 'amt_stmt') {
		$cmp = $a->amt_stmt <=> $b->amt_stmt;
	} elseif ($sortfield === 'amt_imp') {
		$cmp = ($a->amt_imp ?? -999999999.0) <=> ($b->amt_imp ?? -999999999.0);
	} elseif ($sortfield === 'equality') {
		$cmp = ($a->control_validated <=> $b->control_validated);
		if ($cmp === 0) {
			$cmp = ($a->confidence_score <=> $b->confidence_score);
		}
		if ($cmp === 0) {
			$cmp = strcmp($a->match_status, $b->match_status);
		}
	} elseif ($sortfield === 'reconcil') {
		$cmp = strcmp($a->reconcil_status, $b->reconcil_status);
	} else {
		$cmp = $a->bdate_ts <=> $b->bdate_ts;
	}
	if ($cmp === 0) {
		$cmp = $a->rowid <=> $b->rowid;
	}
	return $cmp * $dir;
});

// Action: Export CSV of filtered rows
if ($action == 'export_csv') {
	$filename = 'controle_rapprochement_'.dol_print_date(dol_now(), '%Y%m%d_%H%M%S').'.csv';
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="'.$filename.'"');
	header('Cache-Control: max-age=0');

	$out = fopen('php://output', 'w');
	if ($out !== false) {
		fwrite($out, "\xEF\xBB\xBF");
		$delimiter = ';';
		fputcsv($out, array(
			$langs->transnoentitiesnoconv("LineId"),
			$langs->transnoentitiesnoconv("Origin"),
			$langs->transnoentitiesnoconv("BankAccount"),
			$langs->transnoentitiesnoconv("Date"),
			$langs->transnoentitiesnoconv("Label"),
			$langs->transnoentitiesnoconv("Ref"),
			$langs->transnoentitiesnoconv("StatementAmount"),
			$langs->transnoentitiesnoconv("ImportAmount"),
			$langs->transnoentitiesnoconv("EqualityCheck"),
			$langs->transnoentitiesnoconv("PieceStatus"),
			$langs->transnoentitiesnoconv("ReconciliationStatus"),
		), $delimiter);

		foreach ($filteredRows as $row) {
			$accLabel = isset($reconcilable_accounts[$row->id_account]) ? $reconcilable_accounts[$row->id_account]->display_name : '#'.$row->id_account;
			$origTxt = isset($row->origin_info['label']) ? $row->origin_info['label'] : '';
			if ($row->imp_origin_info && $row->imp_id > 0 && $row->imp_id !== $row->rowid) {
				$origTxt .= ' / '.$row->imp_origin_info['label'];
			}
			$refTxt = $row->stmt_ref.($row->iso_ref !== '' ? ' / '.$row->iso_ref : '');
			$impAmtStr = ($row->amt_imp !== null) ? number_format((float) $row->amt_imp, 2, ',', '') : '';
			if ($row->match_status === 'equal') {
				$eqTxt = $langs->transnoentitiesnoconv("EqualityEqual");
			} elseif ($row->match_status === 'diff') {
				$eqTxt = $langs->transnoentitiesnoconv("EqualityDiff", price($row->diff_amount));
			} else {
				$eqTxt = $langs->transnoentitiesnoconv("EqualityMissingImport");
			}
			$pieceTexts = array();
			foreach ($row->pieces as $p) {
				$pieceTexts[] = $p['ref'].' ('.$p['status_label'].')';
			}
			$pieceTxt = !empty($pieceTexts) ? implode(', ', $pieceTexts) : $langs->transnoentitiesnoconv("NoLinkedPiece");
			if ($row->reconcil_status === 'reconciled') {
				$recTxt = $langs->transnoentitiesnoconv("ReconcilDone").($row->bank_num_releve !== '' ? ' ('.$row->bank_num_releve.')' : '');
			} elseif ($row->reconcil_status === 'linked') {
				$recTxt = $langs->transnoentitiesnoconv("ReconcilBankFoundNotConciliated", (string) $row->bank_id);
			} else {
				$recTxt = $langs->transnoentitiesnoconv("ReconcilMissingBankEntry");
			}

			fputcsv($out, array(
				$row->rowid.($row->imp_id > 0 && $row->imp_id !== $row->rowid ? ' / imp#'.$row->imp_id : ''),
				$origTxt,
				$accLabel,
				dol_print_date($row->bdate_ts, '%d/%m/%Y'),
				$row->label,
				$refTxt,
				number_format((float) $row->amt_stmt, 2, ',', ''),
				$impAmtStr,
				$eqTxt,
				$pieceTxt,
				$recTxt,
			), $delimiter);
		}
		fclose($out);
	}
	$db->close();
	exit;
}

$nbtotalofrecords = count($filteredRows);
if ($limit > 0 && $limit != $conf->liste_limit) {
	$pageRows = array_slice($filteredRows, $offset, $limit);
} else {
	$pageRows = ($limit > 0) ? array_slice($filteredRows, $offset, $limit) : $filteredRows;
}
$num = count($filteredRows) - $offset;
if ($num < 0) {
	$num = 0;
}

$param = '&mainmenu=accountancy';
if ($contextpage != 'ezcomptabankcontrollist') {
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
if (!empty($search_date_start)) {
	$param .= '&search_date_startday='.dol_print_date($search_date_start, '%d');
	$param .= '&search_date_startmonth='.dol_print_date($search_date_start, '%m');
	$param .= '&search_date_startyear='.dol_print_date($search_date_start, '%Y');
}
if (!empty($search_date_end)) {
	$param .= '&search_date_endday='.dol_print_date($search_date_end, '%d');
	$param .= '&search_date_endmonth='.dol_print_date($search_date_end, '%m');
	$param .= '&search_date_endyear='.dol_print_date($search_date_end, '%Y');
}
if ($search_label !== '') {
	$param .= '&search_label='.urlencode($search_label);
}
if ($search_ref !== '') {
	$param .= '&search_ref='.urlencode($search_ref);
}
if ($search_amt_stmt !== '') {
	$param .= '&search_amt_stmt='.urlencode($search_amt_stmt);
}
if ($search_match !== '') {
	$param .= '&search_match='.urlencode($search_match);
}
if ($search_piece !== '') {
	$param .= '&search_piece='.urlencode($search_piece);
}
if ($search_reconcil !== '') {
	$param .= '&search_reconcil='.urlencode($search_reconcil);
}
if ($search_stmt_ref !== '') {
	$param .= '&search_stmt_ref='.urlencode($search_stmt_ref);
}

$arrayofselected = is_array($toselect) ? $toselect : array();
$arrayofmassactions = array();
if ($can_validate_control) {
	$arrayofmassactions['validate_equality'] = img_picto('', 'check', 'class="pictofixedwidth"').$langs->trans("ValidateEqualityMass");
	$arrayofmassactions['create_import_from_statement'] = img_picto('', 'add', 'class="pictofixedwidth"').$langs->trans("CreateImportFromStatementMass");
	$arrayofmassactions['unvalidate_equality'] = img_picto('', 'undo', 'class="pictofixedwidth"').$langs->trans("UnvalidateEqualityMass");
}
$massactionbutton = $form->selectMassAction('', $arrayofmassactions);

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage, (string) $conf->main_checkbox_left_column);
if ($massactionbutton) {
	$selectedfields .= $form->showCheckAddButtons('checkforselect', 1);
}

/*
 * View
 */

$title = $langs->trans("ReconciliationControlMenu");
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-ezcompta page-bankstatement-control');

print '<style>
.ezc-ctrl-kpi-bar {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	margin-bottom: 12px;
}
.ezc-ctrl-kpi {
	background: #fff;
	border: 1px solid #e2e8f0;
	border-radius: 6px;
	padding: 8px 14px;
	min-width: 155px;
	box-shadow: 0 1px 2px rgba(0,0,0,0.03);
}
.ezc-ctrl-kpi-lbl {
	font-size: 11px;
	color: #64748b;
	margin-bottom: 2px;
}
.ezc-ctrl-kpi-val {
	font-size: 15px;
	font-weight: 700;
}
</style>';

$newcardbutton = dolGetButtonTitle($langs->trans('ExportCSV'), '', 'fa fa-file-csv', $_SERVER["PHP_SELF"].'?action=export_csv&token='.newToken().$param, '', 1);
$newcardbutton .= dolGetButtonTitleSeparator();
$newcardbutton .= dolGetButtonTitle($langs->trans('Dashboard'), '', 'fa fa-th-large', dol_buildpath('/ezcompta/bankstatement_dashboard.php', 1).'?mainmenu=accountancy', '', 1);
$newcardbutton .= dolGetButtonTitle($langs->trans('BankStatements'), '', 'fa fa-list', dol_buildpath('/ezcompta/bankstatement_list.php', 1).'?mainmenu=accountancy&search_status=3', '', 1);

print '<form method="POST" id="searchFormList" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" value="list">';
print '<input type="hidden" name="sortfield" value="'.dol_escape_htmltag($sortfield).'">';
print '<input type="hidden" name="sortorder" value="'.dol_escape_htmltag($sortorder).'">';
print '<input type="hidden" name="page" value="'.((int) $page).'">';
print '<input type="hidden" name="limit" value="'.((int) $limit).'">';
print '<input type="hidden" name="contextpage" value="'.dol_escape_htmltag($contextpage).'">';

print_barre_liste($langs->trans("ReconciliationControlTitle"), $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, 'fa-balance-scale', 0, $newcardbutton, '', $limit, 0, 0, 1);

print '<div class="opacitymedium marginbottomonly">'.$langs->trans("ReconciliationControlSubtitle").'</div>';

// Summary KPI bar
print '<div class="ezc-ctrl-kpi-bar">';
print '<div class="ezc-ctrl-kpi"><div class="ezc-ctrl-kpi-lbl">'.$langs->trans("SummaryLockedLines").'</div><div class="ezc-ctrl-kpi-val">'.((int) $summary['total']).'</div></div>';
print '<div class="ezc-ctrl-kpi"><div class="ezc-ctrl-kpi-lbl">'.$langs->trans("SummaryMatchedEqual").'</div><div class="ezc-ctrl-kpi-val" style="color:#15803d;">'.((int) $summary['equal']).'</div></div>';
print '<div class="ezc-ctrl-kpi"><div class="ezc-ctrl-kpi-lbl">'.$langs->trans("SummaryValidatedManual").'</div><div class="ezc-ctrl-kpi-val" style="color:#0f766e;">'.((int) $summary['validated_manual']).' / '.((int) $summary['equal']).'</div></div>';
print '<div class="ezc-ctrl-kpi"><div class="ezc-ctrl-kpi-lbl">'.$langs->trans("SummaryAmountDiff").'</div><div class="ezc-ctrl-kpi-val" style="color:'.($summary['diff'] > 0 ? '#dc2626' : '#64748b').';">'.((int) $summary['diff']).'</div></div>';
print '<div class="ezc-ctrl-kpi"><div class="ezc-ctrl-kpi-lbl">'.$langs->trans("SummaryMissingImport").'</div><div class="ezc-ctrl-kpi-val" style="color:'.($summary['missing'] > 0 ? '#b45309' : '#64748b').';">'.((int) $summary['missing']).'</div></div>';
print '<div class="ezc-ctrl-kpi"><div class="ezc-ctrl-kpi-lbl">'.$langs->trans("SummaryReconciled").'</div><div class="ezc-ctrl-kpi-val" style="color:#1d4ed8;">'.((int) $summary['reconciled']).' / '.((int) $summary['total']).'</div></div>';
print '</div>';

print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal liste">'."\n";
print '<thead>';

// Filter row
print '<tr class="liste_titre_filter">';
if (!empty($conf->main_checkbox_left_column)) {
	print '<td class="liste_titre center maxwidthsearch actioncolumn nowrap" id="action_column_left">';
	print $form->showFilterButtons('left');
	print '</td>';
}
if (!empty($arrayfields['rowid']['checked'])) {
	print '<td class="liste_titre center"><input type="text" class="flat maxwidth50 center" name="search_rowid" value="'.dol_escape_htmltag($search_rowid).'"></td>';
}
if (!empty($arrayfields['origin']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_source" class="flat maxwidth125">';
	print '<option value="">&nbsp;</option>';
	print '<option value="statement"'.($search_source === 'statement' ? ' selected' : '').'>'.$langs->trans("OriginBankStatement").'</option>';
	print '<option value="ofx"'.($search_source === 'ofx' ? ' selected' : '').'>'.$langs->trans("OriginImportOfx").'</option>';
	print '<option value="camt053"'.($search_source === 'camt053' ? ' selected' : '').'>'.$langs->trans("OriginImportCamt053").'</option>';
	print '<option value="csv"'.($search_source === 'csv' ? ' selected' : '').'>'.$langs->trans("OriginImportCsv").'</option>';
	print '<option value="manual"'.($search_source === 'manual' ? ' selected' : '').'>'.$langs->trans("OriginImportManual").'</option>';
	print '<option value="from_statement"'.($search_source === 'from_statement' ? ' selected' : '').'>'.$langs->trans("OriginImportFromStatement").'</option>';
	print '</select>';
	print '</td>';
}
if (!empty($arrayfields['id_account']['checked'])) {
	print '<td class="liste_titre">';
	print '<select name="search_account" class="flat maxwidth150">';
	print '<option value="0">&nbsp;</option>';
	foreach ($reconcilable_accounts as $accId => $acc) {
		print '<option value="'.$accId.'"'.($accId == $search_account ? ' selected' : '').'>'.dol_escape_htmltag($acc->display_name).'</option>';
	}
	print '</select>';
	print '</td>';
}
if (!empty($arrayfields['bdate']['checked'])) {
	print '<td class="liste_titre nowrap">';
	print '<div class="nowrap">'.$form->selectDate($search_date_start ? $search_date_start : '', 'search_date_start', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('From')).'</div>';
	print '<div class="nowrap">'.$form->selectDate($search_date_end ? $search_date_end : '', 'search_date_end', 0, 0, 1, '', 1, 0, 0, '', '', '', '', 1, '', $langs->trans('to')).'</div>';
	print '</td>';
}
if (!empty($arrayfields['label']['checked'])) {
	print '<td class="liste_titre"><input type="text" class="flat maxwidth150" name="search_label" value="'.dol_escape_htmltag($search_label).'"></td>';
}
if (!empty($arrayfields['ref']['checked'])) {
	print '<td class="liste_titre"><input type="text" class="flat maxwidth100" name="search_ref" value="'.dol_escape_htmltag($search_ref).'"></td>';
}
if (!empty($arrayfields['amt_stmt']['checked'])) {
	print '<td class="liste_titre right"><input type="text" class="flat maxwidth75 right" name="search_amt_stmt" value="'.dol_escape_htmltag($search_amt_stmt).'"></td>';
}
if (!empty($arrayfields['amt_imp']['checked'])) {
	print '<td class="liste_titre"></td>';
}
if (!empty($arrayfields['equality']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_match" class="flat maxwidth125">';
	print '<option value="">&nbsp;</option>';
	print '<option value="equal"'.($search_match === 'equal' ? ' selected' : '').'>'.$langs->trans("EqualityEqual").'</option>';
	print '<option value="validated"'.($search_match === 'validated' ? ' selected' : '').'>'.$langs->trans("EqualityValidatedManual").'</option>';
	print '<option value="to_validate"'.($search_match === 'to_validate' ? ' selected' : '').'>'.$langs->trans("EqualityValidationPending").'</option>';
	print '<option value="diff"'.($search_match === 'diff' ? ' selected' : '').'>'.$langs->trans("SummaryAmountDiff").'</option>';
	print '<option value="missing"'.($search_match === 'missing' ? ' selected' : '').'>'.$langs->trans("EqualityMissingImport").'</option>';
	print '</select>';
	print '</td>';
}
if (!empty($arrayfields['piece']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_piece" class="flat maxwidth125">';
	print '<option value="">&nbsp;</option>';
	print '<option value="has_piece"'.($search_piece === 'has_piece' ? ' selected' : '').'>'.$langs->trans("PieceStatus").' OK</option>';
	print '<option value="paid"'.($search_piece === 'paid' ? ' selected' : '').'>'.$langs->trans("PieceStatusPaid").'</option>';
	print '<option value="unpaid"'.($search_piece === 'unpaid' ? ' selected' : '').'>'.$langs->trans("PieceStatusUnpaid").'</option>';
	print '<option value="no_piece"'.($search_piece === 'no_piece' ? ' selected' : '').'>'.$langs->trans("NoLinkedPiece").'</option>';
	print '</select>';
	print '</td>';
}
if (!empty($arrayfields['reconcil']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_reconcil" class="flat maxwidth125">';
	print '<option value="">&nbsp;</option>';
	print '<option value="reconciled"'.($search_reconcil === 'reconciled' ? ' selected' : '').'>'.$langs->trans("ReconcilDone").'</option>';
	print '<option value="linked"'.($search_reconcil === 'linked' ? ' selected' : '').'>'.$langs->trans("PieceStatus").' / '.$langs->trans("ReconcilMissingBankEntry").'</option>';
	print '<option value="unreconciled"'.($search_reconcil === 'unreconciled' ? ' selected' : '').'>'.$langs->trans("ReconcilMissingBankEntry").'</option>';
	print '</select>';
	print '</td>';
}
if (empty($conf->main_checkbox_left_column)) {
	print '<td class="liste_titre center maxwidthsearch actioncolumn nowrap" id="action_column_right">';
	print $form->showFilterButtons();
	print '</td>';
}
print '</tr>'."\n";

// Column headers
print '<tr class="liste_titre">';
if (!empty($conf->main_checkbox_left_column)) {
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
}
if (!empty($arrayfields['rowid']['checked'])) {
	print_liste_field_titre($arrayfields['rowid']['label'], $_SERVER["PHP_SELF"], 'rowid', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['origin']['checked'])) {
	print_liste_field_titre($arrayfields['origin']['label'], $_SERVER["PHP_SELF"], '', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['id_account']['checked'])) {
	print_liste_field_titre($arrayfields['id_account']['label'], $_SERVER["PHP_SELF"], 'id_account', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['bdate']['checked'])) {
	print_liste_field_titre($arrayfields['bdate']['label'], $_SERVER["PHP_SELF"], 'bdate', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['label']['checked'])) {
	print_liste_field_titre($arrayfields['label']['label'], $_SERVER["PHP_SELF"], 'label', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['ref']['checked'])) {
	print_liste_field_titre($arrayfields['ref']['label'], $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['amt_stmt']['checked'])) {
	print_liste_field_titre($arrayfields['amt_stmt']['label'], $_SERVER["PHP_SELF"], 'amt_stmt', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['amt_imp']['checked'])) {
	print_liste_field_titre($arrayfields['amt_imp']['label'], $_SERVER["PHP_SELF"], 'amt_imp', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['equality']['checked'])) {
	print_liste_field_titre($arrayfields['equality']['label'], $_SERVER["PHP_SELF"], 'equality', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['piece']['checked'])) {
	print_liste_field_titre($arrayfields['piece']['label'], $_SERVER["PHP_SELF"], '', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['reconcil']['checked'])) {
	print_liste_field_titre($arrayfields['reconcil']['label'], $_SERVER["PHP_SELF"], 'reconcil', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (empty($conf->main_checkbox_left_column)) {
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
}
print '</tr></thead>'."\n";
print '<tbody>';

$totalStmtPage = 0.0;
$totalImpPage = 0.0;
$nbVisibleCols = 1;
foreach ($arrayfields as $fieldInfo) {
	if (!empty($fieldInfo['checked'])) {
		$nbVisibleCols++;
	}
}

foreach ($pageRows as $row) {
	$totalStmtPage += $row->amt_stmt;
	if ($row->amt_imp !== null) {
		$totalImpPage += $row->amt_imp;
	}
	$accLabel = isset($reconcilable_accounts[$row->id_account]) ? $reconcilable_accounts[$row->id_account]->display_name : '#'.$row->id_account;
	$stmtUrl = dol_buildpath('/ezcompta/bankstatement_card.php', 1).'?mainmenu=accountancy&id='.((int) $row->fk_bank_record_statement);

	print '<tr data-rowid="'.((int) $row->rowid).'" class="oddeven row-with-select">';
	if (!empty($conf->main_checkbox_left_column)) {
		print '<td class="nowrap center">';
		if ($massactionbutton || $massaction) {
			$selected = in_array((int) $row->rowid, $arrayofselected) ? 1 : 0;
			print '<input id="cb'.((int) $row->rowid).'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.((int) $row->rowid).'"'.($selected ? ' checked="checked"' : '').'>';
		}
		print '</td>';
	}
	// 1. ID
	if (!empty($arrayfields['rowid']['checked'])) {
		print '<td class="center nowrap font-small">';
		print '<a href="'.dolPrintHTMLForAttributeUrl($stmtUrl).'" title="'.dol_escape_htmltag($row->stmt_ref).'"><b>'.((int) $row->rowid).'</b></a>';
		if ($row->imp_id > 0 && $row->imp_id !== $row->rowid) {
			$impUrl = dol_buildpath('/ezcompta/bankstatement_import.php', 1).'?mainmenu=accountancy&mode=list&search_rowid='.((int) $row->imp_id);
			print '<div class="font-small opacitymedium"><a href="'.dolPrintHTMLForAttributeUrl($impUrl).'">imp#'.((int) $row->imp_id).'</a></div>';
		}
		print '</td>';
	}
	// 2. Origine
	if (!empty($arrayfields['origin']['checked'])) {
		print '<td class="center nowrap">';
		print $row->origin_badge_html;
		if ($row->imp_origin_badge_html !== '') {
			print '<div class="margintoponly">'.$row->imp_origin_badge_html.'</div>';
		}
		print '</td>';
	}
	// 3. Compte
	if (!empty($arrayfields['id_account']['checked'])) {
		print '<td class="tdoverflowmax150" title="'.dol_escape_htmltag($accLabel).'">'.dol_escape_htmltag($accLabel).'</td>';
	}
	// 4. Date
	if (!empty($arrayfields['bdate']['checked'])) {
		print '<td class="nowrap">'.dol_print_date($row->bdate_ts, 'day');
		if ($row->imp_bdate_ts > 0 && dol_print_date($row->bdate_ts, '%Y-%m-%d') !== dol_print_date($row->imp_bdate_ts, '%Y-%m-%d')) {
			print '<div class="font-small opacitymedium">imp: '.dol_print_date($row->imp_bdate_ts, 'day').'</div>';
		}
		print '</td>';
	}
	// 5. Libellé
	if (!empty($arrayfields['label']['checked'])) {
		print '<td><b>'.dol_escape_htmltag($row->label).'</b>';
		if ($row->imp_label !== '' && $row->imp_label !== $row->label) {
			print '<div class="font-small opacitymedium">imp: '.dol_escape_htmltag($row->imp_label).'</div>';
		}
		print '</td>';
	}
	// 6. Réf
	if (!empty($arrayfields['ref']['checked'])) {
		print '<td class="nowrap">';
		print '<a href="'.dolPrintHTMLForAttributeUrl($stmtUrl).'" class="badge badge-info"><span class="fas fa-lock paddingright"></span>'.dol_escape_htmltag($row->stmt_ref).'</a>';
		if ($row->iso_ref !== '') {
			print '<div class="margintoponly"><span class="badge badge-secondary font-small"><span class="fas fa-fingerprint paddingright"></span>'.dol_escape_htmltag($row->iso_ref).'</span></div>';
		}
		print '</td>';
	}
	// 7. Montant relevés (base légale)
	if (!empty($arrayfields['amt_stmt']['checked'])) {
		$clsStmt = ($row->amt_stmt >= 0) ? 'color-success' : 'color-danger';
		$signStmt = ($row->amt_stmt >= 0) ? '+ ' : '- ';
		print '<td class="right nowrap bold '.$clsStmt.'">'.$signStmt.price(abs($row->amt_stmt)).'</td>';
	}
	// 8. Montant import
	if (!empty($arrayfields['amt_imp']['checked'])) {
		print '<td class="right nowrap">';
		if ($row->amt_imp !== null) {
			$clsImp = ($row->amt_imp >= 0) ? 'color-success' : 'color-danger';
			$signImp = ($row->amt_imp >= 0) ? '+ ' : '- ';
			print '<span class="bold '.$clsImp.'">'.$signImp.price(abs($row->amt_imp)).'</span>';
		} else {
			print '<span class="opacitymedium">&mdash;</span>';
		}
		print '</td>';
	}
	// 9. Vérification si égale + indicateur de confiance + validation manuelle
	if (!empty($arrayfields['equality']['checked'])) {
		$confCss = ($row->confidence_level === 'high') ? 'badge-status4' : (($row->confidence_level === 'medium') ? 'badge-info' : 'badge-status8');
		$confTip = $langs->trans("ConfidenceScore").': '.$row->confidence_score.'% — '.$row->confidence_reason;
		if ($row->control_validated) {
			$confTip .= '<br><b>'.$langs->trans("EqualityValidatedManual").'</b>';
		}
		print '<td class="center nowrap">';
		if ($row->match_status === 'equal') {
			if ($row->control_validated) {
				print '<span class="badge badge-status4 classfortooltip" title="'.dolPrintHTMLForAttribute($confTip).'"><span class="fas fa-check-double paddingright"></span>'.$langs->trans("EqualityValidatedManual").'</span> ';
			} else {
				print '<span class="badge badge-status4 classfortooltip" title="'.dolPrintHTMLForAttribute($confTip).'"><span class="fas fa-check paddingright"></span>'.$langs->trans("EqualityEqual").'</span> ';
			}
			print '<span class="badge '.$confCss.' font-small classfortooltip" title="'.dolPrintHTMLForAttribute($confTip).'">'.((int) $row->confidence_score).'%</span>';
			if ($can_validate_control) {
				if (!$row->control_validated) {
					print ' <a href="'.$_SERVER["PHP_SELF"].'?action=validate_single_equality&lineid='.((int) $row->rowid).'&token='.newToken().$param.'" title="'.dol_escape_htmltag($langs->trans("ValidateEqualityMass")).'">'.img_picto($langs->trans("ValidateEqualityMass"), 'check').'</a>';
				} else {
					print ' <a href="'.$_SERVER["PHP_SELF"].'?action=unvalidate_single_equality&lineid='.((int) $row->rowid).'&token='.newToken().$param.'" class="opacitymedium" title="'.dol_escape_htmltag($langs->trans("UnvalidateEqualityMass")).'">'.img_picto($langs->trans("UnvalidateEqualityMass"), 'undo').'</a>';
				}
			}
		} elseif ($row->match_status === 'diff') {
			print '<span class="badge badge-status8 classfortooltip" title="'.dolPrintHTMLForAttribute($confTip).'"><span class="fas fa-exclamation-triangle paddingright"></span>'.$langs->trans("EqualityDiff", price($row->diff_amount)).'</span> ';
			print '<span class="badge '.$confCss.' font-small classfortooltip" title="'.dolPrintHTMLForAttribute($confTip).'">'.((int) $row->confidence_score).'%</span>';
		} else {
			print '<span class="badge badge-warning opacitymedium classfortooltip" title="'.dolPrintHTMLForAttribute($confTip).'">'.$langs->trans("EqualityMissingImport").'</span>';
			if ($can_validate_control) {
				print ' <a href="'.$_SERVER["PHP_SELF"].'?action=create_single_import_from_statement&lineid='.((int) $row->rowid).'&token='.newToken().$param.'" title="'.dol_escape_htmltag($langs->trans("CreateImportFromStatementTip")).'">'.img_picto($langs->trans("CreateImportFromStatementTip"), 'add').'</a>';
			}
		}
		print '</td>';
	}
	// 10. État de la pièce
	if (!empty($arrayfields['piece']['checked'])) {
		print '<td class="center">';
		if (!empty($row->pieces)) {
			foreach ($row->pieces as $p) {
				$tipAttr = !empty($p['tooltip']) ? ' class="classfortooltip" title="'.dolPrintHTMLForAttribute($p['tooltip']).'"' : '';
				print '<div class="nowrap">';
				print '<a href="'.dolPrintHTMLForAttributeUrl($p['url']).'" target="_blank"'.$tipAttr.'>'.dol_escape_htmltag($p['ref']).'</a> ';
				print '<span class="badge '.$p['status_css'].' font-small classfortooltip"'.(!empty($p['tooltip']) ? ' title="'.dolPrintHTMLForAttribute($p['tooltip']).'"' : '').'>'.dol_escape_htmltag($p['status_label']).'</span>';
				print '</div>';
			}
		} else {
			print '<span class="opacitymedium font-small">'.$langs->trans("NoLinkedPiece").'</span>';
		}
		print '</td>';
	}
	// 11. Rapprochement
	if (!empty($arrayfields['reconcil']['checked'])) {
		print '<td class="center nowrap">';
		if ($row->reconcil_status === 'reconciled') {
			$bankUrl = DOL_URL_ROOT.'/compta/bank/line.php?rowid='.((int) $row->bank_id);
			print '<a href="'.dolPrintHTMLForAttributeUrl($bankUrl).'" target="_blank" class="badge badge-status4"><span class="fas fa-check-double paddingright"></span>'.$langs->trans("ReconcilDone").($row->bank_num_releve !== '' ? ' ('.dol_escape_htmltag($row->bank_num_releve).')' : '').'</a>';
		} elseif ($row->reconcil_status === 'linked') {
			$bankUrl = DOL_URL_ROOT.'/compta/bank/line.php?rowid='.((int) $row->bank_id);
			print '<a href="'.dolPrintHTMLForAttributeUrl($bankUrl).'" target="_blank" class="badge badge-info">'.$langs->trans("ReconcilBankFoundNotConciliated", (string) $row->bank_id).'</a>';
		} else {
			print '<span class="badge badge-status0 opacitymedium">'.$langs->trans("ReconcilMissingBankEntry").'</span>';
		}
		print '</td>';
	}
	if (empty($conf->main_checkbox_left_column)) {
		print '<td class="nowrap center">';
		if ($massactionbutton || $massaction) {
			$selected = in_array((int) $row->rowid, $arrayofselected) ? 1 : 0;
			print '<input id="cb'.((int) $row->rowid).'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.((int) $row->rowid).'"'.($selected ? ' checked="checked"' : '').'>';
		}
		print '</td>';
	}
	print '</tr>'."\n";
}

if (count($pageRows) == 0) {
	print '<tr><td colspan="'.$nbVisibleCols.'" class="opacitymedium center paddingtop paddingbottom">'.$langs->trans("NoLockedStatementLinesFound").'</td></tr>';
} else {
	print '<tr class="liste_total">';
	if (!empty($conf->main_checkbox_left_column)) {
		print '<td class="liste_total"></td>';
	}
	$firstCol = true;
	foreach ($arrayfields as $fk => $finfo) {
		if (empty($finfo['checked'])) {
			continue;
		}
		if ($fk === 'amt_stmt') {
			$signTotStmt = ($totalStmtPage >= 0) ? '+ ' : '- ';
			print '<td class="liste_total right bold nowrap">'.$signTotStmt.price(abs($totalStmtPage)).'</td>';
		} elseif ($fk === 'amt_imp') {
			$signTotImp = ($totalImpPage >= 0) ? '+ ' : '- ';
			print '<td class="liste_total right bold nowrap">'.$signTotImp.price(abs($totalImpPage)).'</td>';
		} elseif ($fk === 'equality') {
			$netDiffPage = round($totalStmtPage - $totalImpPage, 2);
			print '<td class="liste_total center bold nowrap">'.price($netDiffPage).'</td>';
		} else {
			print '<td class="liste_total'.($firstCol ? ' bold' : '').'">'.($firstCol ? $langs->trans("Total").' ('.count($pageRows).')' : '').'</td>';
		}
		$firstCol = false;
	}
	if (empty($conf->main_checkbox_left_column)) {
		print '<td class="liste_total"></td>';
	}
	print '</tr>'."\n";
}

print '</tbody></table></div></form>';

llxFooter();
$db->close();
