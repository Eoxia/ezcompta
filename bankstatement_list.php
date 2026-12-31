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
 * \file        bankstatement_list.php
 * \ingroup     ezcompta
 * \brief       Standard Dolibarr list page for Bank Statements (BankRecord)
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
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
// Try main.inc.php using relative path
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
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
if (isModEnabled('category')) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcategory.class.php';
}
dol_include_once('/ezcompta/class/bankrecord.class.php');
dol_include_once('/ezcompta/lib/ezcompta.lib.php');
dol_include_once('/ezcompta/lib/ezcompta_bankstatement.lib.php');

// Security check
if (!$user->hasRight('ezcompta', 'bankrecord', 'read')) {
	accessforbidden();
}

$langs->loadLangs(array("banks", "bills", "categories", "compta", "ezcompta@ezcompta", "other"));

$action = GETPOST('action', 'aZ09');
$massaction = GETPOST('massaction', 'alpha');
$confirm = GETPOST('confirm', 'alpha');
$toselect = GETPOST('toselect', 'array:int');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'ezcomptabankstatementlist';
$preview_id = GETPOSTINT('preview_id');

$search_ref = GETPOST('search_ref', 'alpha');
$search_ref_ext = GETPOST('search_ref_ext', 'alpha');
$search_account = GETPOSTINT('search_account');
$search_status = GETPOST('search_status', 'alpha');
$search_date_start = GETPOSTDATE('search_date_start', '', 'tzuserrel');
$search_date_end = GETPOSTDATE('search_date_end', '', 'tzuserrel');
$search_opening_balance = GETPOST('search_opening_balance', 'alpha');
$search_closing_balance = GETPOST('search_closing_balance', 'alpha');
$search_total_debit = GETPOST('search_total_debit', 'alpha');
$search_total_credit = GETPOST('search_total_credit', 'alpha');
$search_nb_operations = GETPOST('search_nb_operations', 'alpha');
$search_gap = GETPOST('search_gap', 'alpha');
$search_pdf = GETPOST('search_pdf', 'alpha');
$search_category_array = array();
$searchCategoryBankrecordOperator = 0;
if (isModEnabled('category')) {
	$search_category_array = GETPOST('search_category_bankrecord_list', 'array:int');
	if (empty($search_category_array) && GETPOSTINT('search_category_bankrecord') > 0) {
		$search_category_array = array(GETPOSTINT('search_category_bankrecord'));
	}
	if (GETPOSTISSET('formfilteraction')) {
		$searchCategoryBankrecordOperator = GETPOSTINT('search_category_bankrecord_operator');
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
if (empty($sortfield)) {
	$sortfield = 't.dt_from';
}
if (empty($sortorder)) {
	$sortorder = 'DESC';
}

$can_delete = $user->hasRight('ezcompta', 'bankrecord', 'delete');
$can_validate = $user->hasRight('ezcompta', 'bankrecord', 'validate');
$can_lock = $user->hasRight('ezcompta', 'bankrecord', 'lock');
$can_edit = $user->hasRight('ezcompta', 'bankrecord', 'write');

$object = new BankRecord($db);
$error = 0;

$arrayfields = array(
	't.ref'             => array('label' => $langs->trans("Ref"), 'checked' => '1', 'position' => 10),
	't.ref_ext'         => array('label' => $langs->trans("BankStatementRefExt"), 'checked' => '0', 'position' => 15),
	't.fk_bank'         => array('label' => $langs->trans("BankAccount"), 'checked' => '1', 'position' => 20),
	't.dt_from'         => array('label' => $langs->trans("DateStart"), 'checked' => '1', 'position' => 30),
	't.dt_to'           => array('label' => $langs->trans("DateEnd"), 'checked' => '1', 'position' => 40),
	't.opening_balance' => array('label' => $langs->trans("InitialBalance"), 'checked' => '1', 'position' => 50),
	't.closing_balance' => array('label' => $langs->trans("EndingBalance"), 'checked' => '1', 'position' => 60),
	't.total_debit'     => array('label' => $langs->trans("Debit"), 'checked' => '1', 'position' => 70),
	't.total_credit'    => array('label' => $langs->trans("Credit"), 'checked' => '1', 'position' => 80),
	't.nb_operations'   => array('label' => $langs->trans("NbOfOperations"), 'checked' => '1', 'position' => 90),
	'gap'               => array('label' => $langs->trans("BalanceGap"), 'checked' => '1', 'position' => 100),
	'pdf'               => array('label' => $langs->trans("CertifiedPDF"), 'checked' => '1', 'position' => 110),
	'categories'        => array('label' => $langs->trans("Categories"), 'checked' => '1', 'enabled' => isModEnabled('category') ? '1' : '0', 'position' => 115),
	't.status'          => array('label' => $langs->trans("Status"), 'checked' => '1', 'position' => 120),
);
$arrayfields = dol_sort_array($arrayfields, 'position');


/*
 * Actions
 */

if (GETPOST('cancel', 'alpha')) {
	$action = 'list';
	$massaction = '';
}
if (!GETPOST('confirmmassaction', 'alpha') && $massaction != 'presend' && $massaction != 'confirm_presend') {
	$massaction = '';
}

include DOL_DOCUMENT_ROOT.'/core/actions_changeselectedfields.inc.php';

// Purge search criteria
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	$search_ref = '';
	$search_ref_ext = '';
	$search_account = 0;
	$search_status = '';
	$search_date_start = null;
	$search_date_end = null;
	$search_opening_balance = '';
	$search_closing_balance = '';
	$search_total_debit = '';
	$search_total_credit = '';
	$search_nb_operations = '';
	$search_gap = '';
	$search_pdf = '';
	$search_category_array = array();
	$searchCategoryBankrecordOperator = 0;
	$toselect = array();
}

// Action: Delete single statement from row trash icon
if ($action == 'delete' && $confirm == 'yes' && $can_delete && GETPOSTINT('record_id') > 0) {
	$record_id = GETPOSTINT('record_id');
	$record = new BankRecord($db);
	if ($record->fetch($record_id) > 0) {
		$resDel = $record->delete($user);
		if ($resDel > 0) {
			setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
		} else {
			setEventMessages($record->error, $record->errors, 'errors');
		}
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?page=".$page);
	exit;
}

// Mass actions validate / reopen / lock for BankRecord
if ((($massaction == 'validate' || $massaction == 'reopen') && $can_validate) || ($massaction == 'lock' && $can_lock)) {
	$arrayofselected = is_array($toselect) ? array_unique(array_map('intval', $toselect)) : array();
	$arrayofselected = array_filter($arrayofselected, function ($v) {
		return $v > 0;
	});
	if (empty($arrayofselected)) {
		setEventMessages($langs->trans("NoRecordSelected"), null, 'warnings');
	} else {
		// Load selected statements and sort chronologically when locking so M-1 locks before M
		$selectedObjects = array();
		foreach ($arrayofselected as $toselectid) {
			$tmpObj = new BankRecord($db);
			if ($tmpObj->fetch((int) $toselectid) > 0) {
				$selectedObjects[] = $tmpObj;
			}
		}
		if ($massaction == 'lock') {
			usort($selectedObjects, function ($a, $b) {
				return ($a->dt_from <=> $b->dt_from) ?: ($a->id <=> $b->id);
			});
		}
		$db->begin();
		$nbok = 0;
		foreach ($selectedObjects as $objecttmp) {
			if ($massaction == 'validate') {
				$res = $objecttmp->validate($user);
			} elseif ($massaction == 'lock') {
				$res = $objecttmp->lock($user);
			} else {
				$res = $objecttmp->reopen($user);
			}
			if ($res > 0) {
				$nbok++;
			} else {
				setEventMessages($objecttmp->ref.': '.$objecttmp->error, $objecttmp->errors, 'errors');
				$error++;
				break;
			}
		}
		if (!$error) {
			$db->commit();
			setEventMessages($langs->trans($nbok > 1 ? "RecordsModified" : "RecordModifiedSuccessfully", (string) $nbok), null, 'mesgs');
			$toselect = array();
		} else {
			$db->rollback();
		}
	}
	$massaction = '';
}

// Mass actions (delete)
$objectclass = 'BankRecord';
$objectlabel = 'BankStatements';
$permissiontoread = $user->hasRight('ezcompta', 'bankrecord', 'read');
$permissiontoadd = $can_edit;
$permissiontodelete = $can_delete;
$uploaddir = $conf->bank->dir_output;
include DOL_DOCUMENT_ROOT.'/core/actions_massactions.inc.php';
if (!$error && $massaction == 'delete') {
	$toselect = array();
}


/*
 * View
 */

$form = new Form($db);
$formfile = new FormFile($db);

$sql_where = " WHERE t.entity IN (".getEntity('bank_record').")";
if (!empty($search_ref)) {
	$sql_where .= natural_search('t.ref', $search_ref);
}
if (!empty($search_ref_ext)) {
	$sql_where .= natural_search('t.ref_ext', $search_ref_ext);
}
if ($search_account > 0) {
	$sql_where .= " AND t.fk_bank = ".((int) $search_account);
}
if ($search_status != '' && $search_status != '-1') {
	$sql_where .= " AND t.status = ".((int) $search_status);
}
if (!empty($search_date_start)) {
	$sql_where .= " AND t.dt_from >= '".$db->escape(dol_print_date($search_date_start, '%Y-%m-%d'))."'";
}
if (!empty($search_date_end)) {
	$sql_where .= " AND t.dt_to <= '".$db->escape(dol_print_date($search_date_end, '%Y-%m-%d'))."'";
}
if ($search_opening_balance !== '') {
	$sql_where .= natural_search('t.opening_balance', $search_opening_balance, 1);
}
if ($search_closing_balance !== '') {
	$sql_where .= natural_search('t.closing_balance', $search_closing_balance, 1);
}
if ($search_total_debit !== '') {
	$sql_where .= natural_search('t.total_debit', $search_total_debit, 1);
}
if ($search_total_credit !== '') {
	$sql_where .= natural_search('t.total_credit', $search_total_credit, 1);
}
if ($search_nb_operations !== '') {
	$sql_where .= natural_search('t.nb_operations', $search_nb_operations, 1);
}
if ($search_gap === '0' || $search_gap === '1') {
	$gap_expr = "(COALESCE(t.closing_balance, 0) - (COALESCE(t.opening_balance, 0) + COALESCE((SELECT SUM(ABS(bi.amount_credit)) - SUM(ABS(bi.amount_debit)) FROM ".MAIN_DB_PREFIX."bank_import as bi WHERE (bi.fk_bank_record_statement = t.rowid OR bi.fk_bank_record_import = t.rowid) AND bi.deleted_date IS NULL), 0)))";
	if ($search_gap === '0') {
		$sql_where .= " AND ((t.opening_balance IS NULL OR t.closing_balance IS NULL) OR ABS(".$gap_expr.") < 0.001)";
	} else {
		$sql_where .= " AND t.opening_balance IS NOT NULL AND t.closing_balance IS NOT NULL AND ABS(".$gap_expr.") >= 0.001";
	}
}
if ($search_pdf === '1') {
	$sql_where .= " AND t.last_main_doc IS NOT NULL AND t.last_main_doc <> ''";
} elseif ($search_pdf === '0') {
	$sql_where .= " AND (t.last_main_doc IS NULL OR t.last_main_doc = '')";
}
if (isModEnabled('category') && !empty($search_category_array)) {
	$searchCatSqlList = array();
	$listofcatid = '';
	foreach ($search_category_array as $searchCatId) {
		if ((int) $searchCatId === -2) {
			$searchCatSqlList[] = "NOT EXISTS (SELECT ck.fk_bankrecord FROM ".MAIN_DB_PREFIX."categorie_bankrecord as ck WHERE t.rowid = ck.fk_bankrecord)";
		} elseif ((int) $searchCatId > 0) {
			if ($searchCategoryBankrecordOperator == 0) {
				$searchCatSqlList[] = "EXISTS (SELECT ck.fk_bankrecord FROM ".MAIN_DB_PREFIX."categorie_bankrecord as ck WHERE t.rowid = ck.fk_bankrecord AND ck.fk_categorie = ".((int) $searchCatId).")";
			} else {
				$listofcatid .= ($listofcatid ? ', ' : '').((int) $searchCatId);
			}
		}
	}
	if ($listofcatid !== '') {
		$searchCatSqlList[] = "EXISTS (SELECT ck.fk_bankrecord FROM ".MAIN_DB_PREFIX."categorie_bankrecord as ck WHERE t.rowid = ck.fk_bankrecord AND ck.fk_categorie IN (".$db->sanitize($listofcatid)."))";
	}
	if (!empty($searchCatSqlList)) {
		$sql_where .= " AND (".implode($searchCategoryBankrecordOperator == 1 ? ' OR ' : ' AND ', $searchCatSqlList).")";
	}
}

// Count total
$sql_count = "SELECT COUNT(t.rowid) as total FROM ".MAIN_DB_PREFIX."bank_record as t";
$sql_count .= " LEFT JOIN ".MAIN_DB_PREFIX."bank_account as ba ON ba.rowid = t.fk_bank";
$sql_count .= $sql_where;
$res_count = $db->query($sql_count);
$nbtotalofrecords = 0;
if ($res_count && ($obj_cnt = $db->fetch_object($res_count))) {
	$nbtotalofrecords = (int) $obj_cnt->total;
}

// Select query
$sql = "SELECT t.rowid, t.ref, t.entity, t.ref_ext, t.fk_bank, t.dt_from, t.dt_to, t.opening_balance, t.closing_balance, ";
$sql .= "t.total_debit, t.total_credit, t.nb_operations, t.status, t.last_main_doc, t.date_creation, ";
$sql .= "ba.ref as account_ref, ba.label as account_label, ba.bank as account_bank, ba.iban_prefix as account_iban, ba.number as account_number ";
$sql .= "FROM ".MAIN_DB_PREFIX."bank_record as t ";
$sql .= "LEFT JOIN ".MAIN_DB_PREFIX."bank_account as ba ON ba.rowid = t.fk_bank ";
$sql .= $sql_where;
$sql .= $db->order($sortfield, $sortorder);
$sql .= $db->plimit($limit + 1, $offset);

$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
	exit;
}

$num = $db->num_rows($resql);

$title = $langs->trans("BankStatements");
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-ezcompta page-bankstatement-list');

$param = '';
if ($contextpage != 'ezcomptabankstatementlist') {
	$param .= '&contextpage='.urlencode($contextpage);
}
if (!empty($search_ref)) {
	$param .= '&search_ref='.urlencode($search_ref);
}
if (!empty($search_ref_ext)) {
	$param .= '&search_ref_ext='.urlencode($search_ref_ext);
}
if ($search_account > 0) {
	$param .= '&search_account='.urlencode((string) $search_account);
}
if ($search_status != '' && $search_status != '-1') {
	$param .= '&search_status='.urlencode($search_status);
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
if ($search_opening_balance !== '') {
	$param .= '&search_opening_balance='.urlencode($search_opening_balance);
}
if ($search_closing_balance !== '') {
	$param .= '&search_closing_balance='.urlencode($search_closing_balance);
}
if ($search_total_debit !== '') {
	$param .= '&search_total_debit='.urlencode($search_total_debit);
}
if ($search_total_credit !== '') {
	$param .= '&search_total_credit='.urlencode($search_total_credit);
}
if ($search_nb_operations !== '') {
	$param .= '&search_nb_operations='.urlencode($search_nb_operations);
}
if ($search_gap !== '') {
	$param .= '&search_gap='.urlencode($search_gap);
}
if ($search_pdf !== '') {
	$param .= '&search_pdf='.urlencode($search_pdf);
}
if (!empty($search_category_array)) {
	foreach ($search_category_array as $tmpcat) {
		$param .= '&search_category_bankrecord_list[]='.urlencode((string) $tmpcat);
	}
	if ($searchCategoryBankrecordOperator > 0) {
		$param .= '&search_category_bankrecord_operator='.((int) $searchCategoryBankrecordOperator);
	}
}
if ($preview_id > 0) {
	$param .= '&preview_id='.((int) $preview_id);
}

$arrayofselected = is_array($toselect) ? $toselect : array();
$arrayofmassactions = array();
if (isModEnabled('category') && $can_edit) {
	$arrayofmassactions['preaffecttag'] = img_picto('', 'category', 'class="pictofixedwidth"').$langs->trans("AffectTag");
}
if ($can_validate) {
	$arrayofmassactions['validate'] = img_picto('', 'check', 'class="pictofixedwidth"').$langs->trans("Validate");
	$arrayofmassactions['reopen'] = img_picto('', 'undo', 'class="pictofixedwidth"').$langs->trans("ReOpen");
}
if ($can_lock) {
	$arrayofmassactions['lock'] = '<span class="fas fa-lock paddingright pictofixedwidth"></span>'.$langs->trans("LockStatement");
}
if ($can_delete) {
	$arrayofmassactions['predelete'] = img_picto('', 'delete', 'class="pictofixedwidth"').$langs->trans("Delete");
}
if (in_array($massaction, array('presend', 'predelete'))) {
	$arrayofmassactions = array();
}
$massactionbutton = $form->selectMassAction('', $arrayofmassactions);

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$selectedfields = $form->multiSelectArrayWithCheckbox('selectedfields', $arrayfields, $varpage, (string) $conf->main_checkbox_left_column);
if ($massactionbutton) {
	$selectedfields .= $form->showCheckAddButtons('checkforselect', 1);
}

print '<style>
.ezc-list-split {
	display: flex;
	gap: 16px;
	align-items: flex-start;
}
.ezc-list-main {
	flex: 1 1 100%;
	min-width: 0;
}
.ezc-list-split.is-pdf-open .ezc-list-main {
	flex: 1 1 56%;
}
.ezc-pdf-pane {
	display: none;
	flex: 0 0 44%;
	min-width: 360px;
	position: sticky;
	top: 52px;
	height: calc(100vh - 80px);
	min-height: 540px;
	border: 1px solid #d0d7de;
	border-radius: 6px;
	background: #ffffff;
	box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
	flex-direction: column;
	overflow: hidden;
}
.ezc-list-split.is-pdf-open .ezc-pdf-pane {
	display: flex;
}
.ezc-pdf-pane-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	padding: 8px 12px;
	background: #f6f8fa;
	border-bottom: 1px solid #d0d7de;
}
.ezc-pdf-pane-title {
	font-weight: 600;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
.ezc-pdf-pane-actions {
	display: flex;
	align-items: center;
	gap: 8px;
	flex-shrink: 0;
}
.ezc-pdf-pane-frame {
	flex: 1 1 auto;
	width: 100%;
	border: 0;
	background: #525659;
}
tr.ezc-row-previewing {
	background-color: #eef4fc !important;
}
@media (max-width: 1100px) {
	.ezc-list-split.is-pdf-open {
		flex-direction: column;
	}
	.ezc-list-split.is-pdf-open .ezc-list-main,
	.ezc-pdf-pane {
		flex: 1 1 100%;
		width: 100%;
		position: static;
		height: 70vh;
	}
}
</style>';

print '<form method="POST" id="searchFormList" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" value="list">';
print '<input type="hidden" name="sortfield" value="'.$sortfield.'">';
print '<input type="hidden" name="sortorder" value="'.$sortorder.'">';
print '<input type="hidden" name="page" value="'.$page.'">';
print '<input type="hidden" name="limit" value="'.$limit.'">';
print '<input type="hidden" name="contextpage" value="'.dol_escape_htmltag($contextpage).'">';
print '<input type="hidden" name="preview_id" id="ezc_preview_id" value="'.((int) $preview_id).'">';

// Top Right Buttons
$newcardbutton = '';
$newcardbutton .= '<a class="btnTitle" href="'.dol_buildpath('/ezcompta/bankstatement_dashboard.php', 1).'?mainmenu=accountancy" title="'.$langs->trans("Dashboard").'">';
$newcardbutton .= '<span class="fas fa-th-large paddingright"></span>'.$langs->trans("Dashboard");
$newcardbutton .= '</a> ';
if ($can_edit) {
	$newcardbutton .= '<a class="btnTitle" href="'.dol_buildpath('/ezcompta/bankstatement_card.php', 1).'?mainmenu=accountancy&action=create" title="'.$langs->trans("NewBankStatement").'">';
	$newcardbutton .= '<span class="fas fa-plus-circle paddingright"></span>'.$langs->trans("NewBankStatement");
	$newcardbutton .= '</a>';
}

print_barre_liste($title, $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, 'fa-file-invoice-dollar', 0, $newcardbutton, '', $limit, 0, 0, 1);

$objecttmp = new BankRecord($db);
include DOL_DOCUMENT_ROOT.'/core/tpl/massactions_pre.tpl.php';

$moreforfilter = '';
if (empty($arrayfields['categories']['checked']) && isModEnabled('category') && $user->hasRight('categorie', 'lire')) {
	$formcategory = new FormCategory($db);
	$moreforfilter .= $formcategory->getFilterBox('bankrecord', $search_category_array, 'minwidth200imp minwidth200 widthcentpercentminusx', -1, 1, 1, $langs->transnoentitiesnoconv("Categories"));
}
if (!empty($moreforfilter)) {
	print '<div class="liste_titre liste_titre_bydiv centpercent">';
	print $moreforfilter;
	print '</div>';
}

$active_preview_data = null;

// Pre-buffer rows so we also know if preview_id matches a visible row
$rows_buffer = array();
$i = 0;
while ($i < min($num, $limit)) {
	$obj = $db->fetch_object($resql);
	if (!$obj) {
		break;
	}
	$rows_buffer[] = $obj;
	$i++;
}

// Compute PDF metadata for each row upfront
$row_pdfs = array();
foreach ($rows_buffer as $obj) {
	$pdf_file_name = null;
	$pdf_file_path = null;
	if (!empty($obj->last_main_doc) && file_exists($conf->bank->dir_output.'/'.$obj->last_main_doc)) {
		$pdf_file_path = $conf->bank->dir_output.'/'.$obj->last_main_doc;
		$pdf_file_name = basename($pdf_file_path);
	} else {
		$dir_statement = $conf->bank->dir_output.'/'.$obj->fk_bank.'/statement/'.$obj->rowid;
		if (is_dir($dir_statement)) {
			$files = glob($dir_statement.'/*.pdf');
			if (!empty($files)) {
				$pdf_file_name = basename($files[0]);
				$pdf_file_path = $files[0];
			}
		}
	}
	if ($pdf_file_name) {
		$relativepath = !empty($obj->last_main_doc) ? $obj->last_main_doc : $obj->fk_bank.'/statement/'.$obj->rowid.'/'.$pdf_file_name;
		$inline_url = DOL_URL_ROOT.'/document.php?modulepart=bank&attachment=0&file='.urlencode($relativepath);
		$download_url = DOL_URL_ROOT.'/document.php?modulepart=bank&file='.urlencode($relativepath);
		$row_pdfs[(int) $obj->rowid] = array(
			'name'         => $pdf_file_name,
			'path'         => (string) $pdf_file_path,
			'relativepath' => $relativepath,
			'inline_url'   => $inline_url,
			'download_url' => $download_url,
		);
		if ($preview_id > 0 && (int) $obj->rowid === $preview_id) {
			$active_preview_data = array(
				'id'           => (int) $obj->rowid,
				'ref'          => (string) $obj->ref,
				'name'         => $pdf_file_name,
				'inline_url'   => $inline_url,
				'download_url' => $download_url,
			);
		}
	}
}

$split_class = 'ezc-list-split'.($active_preview_data !== null ? ' is-pdf-open' : '');
print '<div class="'.$split_class.'" id="ezc-list-split">';
print '<div class="ezc-list-main">';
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
// Ref
if (!empty($arrayfields['t.ref']['checked'])) {
	print '<td class="liste_titre"><input type="text" class="flat maxwidth100" name="search_ref" value="'.dol_escape_htmltag($search_ref).'"></td>';
}
// Ref ext
if (!empty($arrayfields['t.ref_ext']['checked'])) {
	print '<td class="liste_titre"><input type="text" class="flat maxwidth100" name="search_ref_ext" value="'.dol_escape_htmltag($search_ref_ext).'"></td>';
}
// Account
if (!empty($arrayfields['t.fk_bank']['checked'])) {
	print '<td class="liste_titre">';
	print '<select name="search_account" class="flat maxwidth150">';
	print '<option value="0">&nbsp;</option>';
	$sql_accounts = "SELECT rowid, ref, label, bank, iban_prefix FROM ".MAIN_DB_PREFIX."bank_account WHERE entity IN (".getEntity('bank_account').") AND clos = 0 AND rappro = 1 ORDER BY label ASC";
	$res_accounts = $db->query($sql_accounts);
	if ($res_accounts) {
		while ($acc = $db->fetch_object($res_accounts)) {
			$acc_txt = trim((string) $acc->label);
			if (!empty($acc->bank) && strcasecmp(trim((string) $acc->bank), $acc_txt) !== 0) {
				$acc_txt = ($acc_txt !== '' ? $acc_txt.' - ' : '').trim((string) $acc->bank);
			}
			if ($acc_txt === '') {
				$acc_txt = (string) $acc->ref;
			}
			$iban_clean = preg_replace('/\s+/', '', (string) $acc->iban_prefix);
			if (strlen($iban_clean) >= 4) {
				$acc_txt .= ' - ...'.substr($iban_clean, -4);
			}
			print '<option value="'.$acc->rowid.'"'.($acc->rowid == $search_account ? ' selected' : '').'>'.dol_escape_htmltag($acc_txt).'</option>';
		}
	}
	print '</select>';
	print '</td>';
}
// Date start
if (!empty($arrayfields['t.dt_from']['checked'])) {
	print '<td class="liste_titre nowrap">'.$form->selectDate($search_date_start ? $search_date_start : '', 'search_date_start', 0, 0, 1, '', 1, 0).'</td>';
}
// Date end
if (!empty($arrayfields['t.dt_to']['checked'])) {
	print '<td class="liste_titre nowrap">'.$form->selectDate($search_date_end ? $search_date_end : '', 'search_date_end', 0, 0, 1, '', 1, 0).'</td>';
}
// Initial balance
if (!empty($arrayfields['t.opening_balance']['checked'])) {
	print '<td class="liste_titre right"><input type="text" class="flat maxwidth75 right" name="search_opening_balance" value="'.dol_escape_htmltag($search_opening_balance).'"></td>';
}
// Ending balance
if (!empty($arrayfields['t.closing_balance']['checked'])) {
	print '<td class="liste_titre right"><input type="text" class="flat maxwidth75 right" name="search_closing_balance" value="'.dol_escape_htmltag($search_closing_balance).'"></td>';
}
// Debit
if (!empty($arrayfields['t.total_debit']['checked'])) {
	print '<td class="liste_titre right"><input type="text" class="flat maxwidth75 right" name="search_total_debit" value="'.dol_escape_htmltag($search_total_debit).'"></td>';
}
// Credit
if (!empty($arrayfields['t.total_credit']['checked'])) {
	print '<td class="liste_titre right"><input type="text" class="flat maxwidth75 right" name="search_total_credit" value="'.dol_escape_htmltag($search_total_credit).'"></td>';
}
// Nb operations
if (!empty($arrayfields['t.nb_operations']['checked'])) {
	print '<td class="liste_titre center"><input type="text" class="flat maxwidth50 center" name="search_nb_operations" value="'.dol_escape_htmltag($search_nb_operations).'"></td>';
}
// Gap
if (!empty($arrayfields['gap']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_gap" class="flat maxwidth100">';
	print '<option value="">&nbsp;</option>';
	print '<option value="0"'.($search_gap === '0' ? ' selected' : '').'>'.$langs->trans("BalanceGapZero").'</option>';
	print '<option value="1"'.($search_gap === '1' ? ' selected' : '').'>'.$langs->trans("BalanceGapNonZero").'</option>';
	print '</select>';
	print '</td>';
}
// PDF
if (!empty($arrayfields['pdf']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_pdf" class="flat maxwidth100">';
	print '<option value="">&nbsp;</option>';
	print '<option value="1"'.($search_pdf === '1' ? ' selected' : '').'>'.$langs->trans("WithPDF").'</option>';
	print '<option value="0"'.($search_pdf === '0' ? ' selected' : '').'>'.$langs->trans("WithoutPDF").'</option>';
	print '</select>';
	print '</td>';
}
// Categories
if (!empty($arrayfields['categories']['checked'])) {
	print '<td class="liste_titre">';
	if (isModEnabled('category') && $user->hasRight('categorie', 'lire')) {
		$categoryArray = $form->select_all_categories('bankrecord', '', '', 64, 0, 2);
		$categoryArray[-2] = '- '.$langs->trans('NotCategorized').' -';
		print Form::multiselectarray('search_category_bankrecord_list', $categoryArray, array_map('strval', $search_category_array), 0, 0, 'minwidth150 maxwidth200 widthcentpercentminusx', 0, 0, '', '', $langs->transnoentitiesnoconv("Categories"));
	}
	print '</td>';
}
// Status
if (!empty($arrayfields['t.status']['checked'])) {
	print '<td class="liste_titre center">';
	print '<select name="search_status" class="flat maxwidth100">';
	print '<option value="-1">&nbsp;</option>';
	print '<option value="0"'.($search_status === '0' ? ' selected' : '').'>'.$langs->trans("Draft").'</option>';
	print '<option value="1"'.($search_status === '1' ? ' selected' : '').'>'.$langs->trans("Validated").'</option>';
	print '<option value="2"'.($search_status === '2' ? ' selected' : '').'>'.$langs->trans("Reconciled").'</option>';
	print '<option value="3"'.($search_status === '3' ? ' selected' : '').'>'.$langs->trans("Locked").'</option>';
	print '<option value="9"'.($search_status === '9' ? ' selected' : '').'>'.$langs->trans("Canceled").'</option>';
	print '</select>';
	print '</td>';
}
// Search action icons
if (empty($conf->main_checkbox_left_column)) {
	print '<td class="liste_titre center maxwidthsearch actioncolumn nowrap" id="action_column_right">';
	$searchpicto = $form->showFilterButtons();
	print $searchpicto;
	print '</td>';
}
print '</tr>'."\n";

// Table Header
print '<tr class="liste_titre">';
if (!empty($conf->main_checkbox_left_column)) {
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
}
if (!empty($arrayfields['t.ref']['checked'])) {
	print_liste_field_titre($arrayfields['t.ref']['label'], $_SERVER["PHP_SELF"], 't.ref', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.ref_ext']['checked'])) {
	print_liste_field_titre($arrayfields['t.ref_ext']['label'], $_SERVER["PHP_SELF"], 't.ref_ext', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.fk_bank']['checked'])) {
	print_liste_field_titre($arrayfields['t.fk_bank']['label'], $_SERVER["PHP_SELF"], 'ba.label', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.dt_from']['checked'])) {
	print_liste_field_titre($arrayfields['t.dt_from']['label'], $_SERVER["PHP_SELF"], 't.dt_from', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.dt_to']['checked'])) {
	print_liste_field_titre($arrayfields['t.dt_to']['label'], $_SERVER["PHP_SELF"], 't.dt_to', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.opening_balance']['checked'])) {
	print_liste_field_titre($arrayfields['t.opening_balance']['label'], $_SERVER["PHP_SELF"], 't.opening_balance', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.closing_balance']['checked'])) {
	print_liste_field_titre($arrayfields['t.closing_balance']['label'], $_SERVER["PHP_SELF"], 't.closing_balance', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.total_debit']['checked'])) {
	print_liste_field_titre($arrayfields['t.total_debit']['label'], $_SERVER["PHP_SELF"], 't.total_debit', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.total_credit']['checked'])) {
	print_liste_field_titre($arrayfields['t.total_credit']['label'], $_SERVER["PHP_SELF"], 't.total_credit', '', $param, 'class="right"', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.nb_operations']['checked'])) {
	print_liste_field_titre($arrayfields['t.nb_operations']['label'], $_SERVER["PHP_SELF"], 't.nb_operations', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['gap']['checked'])) {
	print_liste_field_titre($arrayfields['gap']['label'], $_SERVER["PHP_SELF"], '', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['pdf']['checked'])) {
	print_liste_field_titre($arrayfields['pdf']['label'], $_SERVER["PHP_SELF"], '', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (!empty($arrayfields['categories']['checked'])) {
	print_liste_field_titre($arrayfields['categories']['label'], $_SERVER["PHP_SELF"], '', '', $param, '', $sortfield, $sortorder);
}
if (!empty($arrayfields['t.status']['checked'])) {
	print_liste_field_titre($arrayfields['t.status']['label'], $_SERVER["PHP_SELF"], 't.status', '', $param, 'class="center"', $sortfield, $sortorder);
}
if (empty($conf->main_checkbox_left_column)) {
	print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ')."\n";
}
print '</tr></thead>'."\n";

// Rows
$total_opening = 0.0;
$total_closing = 0.0;
$total_debit = 0.0;
$total_credit = 0.0;
$total_ops = 0;

$record_static = new BankRecord($db);
$account_static = new Account($db);

$visible_cols_order = array();
foreach ($arrayfields as $field_key => $field_info) {
	if (!empty($field_info['checked'])) {
		$visible_cols_order[] = $field_key;
	}
}
$nb_total_cols = count($visible_cols_order) + 1;

foreach ($rows_buffer as $obj) {
	$record_static->id = (int) $obj->rowid;
	$record_static->ref = $obj->ref;
	$record_static->status = (int) $obj->status;
	$record_static->dt_from = $db->jdate($obj->dt_from);
	$record_static->dt_to = $db->jdate($obj->dt_to);
	$record_static->opening_balance = ($obj->opening_balance !== null ? (float) $obj->opening_balance : null);
	$record_static->closing_balance = ($obj->closing_balance !== null ? (float) $obj->closing_balance : null);
	$record_static->total_debit = ($obj->total_debit !== null ? (float) $obj->total_debit : null);
	$record_static->total_credit = ($obj->total_credit !== null ? (float) $obj->total_credit : null);
	$record_static->nb_operations = ($obj->nb_operations !== null ? (int) $obj->nb_operations : null);

	$stats = $record_static->getCalculatedStats();
	$pdf_info = isset($row_pdfs[(int) $obj->rowid]) ? $row_pdfs[(int) $obj->rowid] : null;
	$is_previewing = ($active_preview_data !== null && $active_preview_data['id'] === (int) $obj->rowid);

	print '<tr data-rowid="'.((int) $obj->rowid).'" class="oddeven row-with-select'.($is_previewing ? ' ezc-row-previewing' : '').'">';

	if (!empty($conf->main_checkbox_left_column)) {
		print '<td class="nowrap center">';
		if ($massactionbutton || $massaction) {
			$selected = in_array((int) $obj->rowid, $arrayofselected) ? 1 : 0;
			print '<input id="cb'.((int) $obj->rowid).'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.((int) $obj->rowid).'"'.($selected ? ' checked="checked"' : '').'>';
		}
		print '</td>';
	}

	// Ref
	if (!empty($arrayfields['t.ref']['checked'])) {
		print '<td class="nowrap">';
		print $record_static->getNomUrl(1);
		print '</td>';
	}

	// Ref ext
	if (!empty($arrayfields['t.ref_ext']['checked'])) {
		print '<td class="nowrap">';
		print !empty($obj->ref_ext) ? dol_escape_htmltag((string) $obj->ref_ext) : '<span class="opacitymedium">&mdash;</span>';
		print '</td>';
	}

	// Account
	if (!empty($arrayfields['t.fk_bank']['checked'])) {
		print '<td class="tdoverflowmax200">';
		if ($obj->fk_bank > 0) {
			$account_static->id = (int) $obj->fk_bank;
			$account_static->ref = $obj->account_ref;
			$account_static->label = $obj->account_label;
			$account_static->bank = $obj->account_bank;
			$account_static->iban = $obj->account_iban;
			$account_static->iban_prefix = $obj->account_iban;
			$account_static->number = $obj->account_number;
			print ezcomptaFormatBankAccountLink($account_static);
		} else {
			print '<span class="opacitymedium">&mdash;</span>';
		}
		print '</td>';
	}

	// Date start
	if (!empty($arrayfields['t.dt_from']['checked'])) {
		print '<td class="nowrap">'.dol_print_date($record_static->dt_from, 'day').'</td>';
	}

	// Date end
	if (!empty($arrayfields['t.dt_to']['checked'])) {
		print '<td class="nowrap">'.dol_print_date($record_static->dt_to, 'day').'</td>';
	}

	// Initial balance
	if ($record_static->opening_balance !== null) {
		$total_opening += $record_static->opening_balance;
	}
	if (!empty($arrayfields['t.opening_balance']['checked'])) {
		print '<td class="right nowrap">';
		if ($record_static->opening_balance !== null) {
			print price($record_static->opening_balance);
		} else {
			print '<span class="opacitymedium">&mdash;</span>';
		}
		print '</td>';
	}

	// Ending balance
	if ($record_static->closing_balance !== null) {
		$total_closing += $record_static->closing_balance;
	}
	if (!empty($arrayfields['t.closing_balance']['checked'])) {
		print '<td class="right nowrap bold">';
		if ($record_static->closing_balance !== null) {
			print price($record_static->closing_balance);
		} else {
			print '<span class="opacitymedium">&mdash;</span>';
		}
		print '</td>';
	}

	// Debit
	$disp_deb = ($record_static->total_debit !== null) ? $record_static->total_debit : $stats['calculated_debit'];
	if ($disp_deb > 0) {
		$total_debit += $disp_deb;
	}
	if (!empty($arrayfields['t.total_debit']['checked'])) {
		print '<td class="right nowrap color-danger">';
		if ($disp_deb > 0) {
			print '- '.price($disp_deb);
		} else {
			print '<span class="opacitymedium">0,00</span>';
		}
		print '</td>';
	}

	// Credit
	$disp_crd = ($record_static->total_credit !== null) ? $record_static->total_credit : $stats['calculated_credit'];
	if ($disp_crd > 0) {
		$total_credit += $disp_crd;
	}
	if (!empty($arrayfields['t.total_credit']['checked'])) {
		print '<td class="right nowrap color-success">';
		if ($disp_crd > 0) {
			print '+ '.price($disp_crd);
		} else {
			print '<span class="opacitymedium">0,00</span>';
		}
		print '</td>';
	}

	// Nb operations
	$disp_ops = ($record_static->nb_operations !== null) ? $record_static->nb_operations : $stats['nb_operations'];
	$total_ops += $disp_ops;
	if (!empty($arrayfields['t.nb_operations']['checked'])) {
		print '<td class="center nowrap">'.$disp_ops.'</td>';
	}

	// Gap
	if (!empty($arrayfields['gap']['checked'])) {
		print '<td class="center nowrap">';
		$gap = isset($stats['gap']) ? $stats['gap'] : 0.0;
		if (abs($gap) < 0.001) {
			print '<span class="badge badge-status4 font-small"><span class="fas fa-check paddingright"></span>0,00 €</span>';
		} else {
			print '<span class="badge badge-status8 font-small bold" title="'.dol_escape_htmltag($langs->trans("BalanceGap")).'"><span class="fas fa-exclamation-triangle paddingright"></span>'.price($gap).'</span>';
		}
		print '</td>';
	}

	// PDF
	if (!empty($arrayfields['pdf']['checked'])) {
		print '<td class="center nowrap">';
		if ($pdf_info !== null) {
			print '<a href="'.dol_escape_htmltag($pdf_info['inline_url']).'" class="badge badge-info ezc-open-pdf"'
				.' data-record-id="'.((int) $obj->rowid).'"'
				.' data-record-ref="'.dol_escape_htmltag((string) $obj->ref).'"'
				.' data-pdf-name="'.dol_escape_htmltag($pdf_info['name']).'"'
				.' data-pdf-inline="'.dol_escape_htmltag($pdf_info['inline_url']).'"'
				.' data-pdf-download="'.dol_escape_htmltag($pdf_info['download_url']).'"'
				.' title="'.dol_escape_htmltag($langs->trans("DirectPDFPreview").' - '.$pdf_info['name']).'">';
			print '<span class="fas fa-file-pdf paddingright"></span> '.dol_trunc($pdf_info['name'], 18);
			print '</a> ';
			$fileinfo = array('name' => $pdf_info['name'], 'fullname' => $pdf_info['path']);
			$preview_html = $formfile->showPreview($fileinfo, 'bank', $pdf_info['relativepath'], 0, 'preview=1');
			if ($preview_html) {
				print $preview_html;
			}
		} else {
			print '<span class="opacitymedium">&mdash;</span>';
		}
		print '</td>';
	}

	// Categories
	if (!empty($arrayfields['categories']['checked'])) {
		print '<td class="tdoverflowmax200">';
		if (isModEnabled('category')) {
			print $form->showCategories($record_static->id, 'bankrecord', 1);
		}
		print '</td>';
	}

	// Status
	if (!empty($arrayfields['t.status']['checked'])) {
		print '<td class="center nowrap">'.$record_static->getLibStatut(3).'</td>';
	}

	// Actions
	if (empty($conf->main_checkbox_left_column)) {
		print '<td class="nowrap center">';
		if ($massactionbutton || $massaction) {
			$selected = in_array((int) $obj->rowid, $arrayofselected) ? 1 : 0;
			print '<input id="cb'.((int) $obj->rowid).'" class="flat checkforselect" type="checkbox" name="toselect[]" value="'.((int) $obj->rowid).'"'.($selected ? ' checked="checked"' : '').'>';
		}
		print '</td>';
	}

	print '</tr>'."\n";
}

if (count($rows_buffer) == 0) {
	print '<tr><td colspan="'.$nb_total_cols.'" class="opacitymedium center paddingtop paddingbottom">'.$langs->trans("NoRecordFound").'</td></tr>';
}

// Table Footer (Totals) aligned dynamically with visible columns
if (count($rows_buffer) > 0) {
	print '<tr class="liste_total">';
	if (!empty($conf->main_checkbox_left_column)) {
		print '<td class="liste_total"></td>';
	}
	$first_col = true;
	foreach ($visible_cols_order as $field_key) {
		if ($field_key === 't.opening_balance') {
			print '<td class="liste_total right bold nowrap">'.($first_col ? $langs->trans("Total").' ' : '').price($total_opening).'</td>';
		} elseif ($field_key === 't.closing_balance') {
			print '<td class="liste_total right bold nowrap">'.($first_col ? $langs->trans("Total").' ' : '').price($total_closing).'</td>';
		} elseif ($field_key === 't.total_debit') {
			print '<td class="liste_total right bold color-danger nowrap">'.($first_col ? $langs->trans("Total").' ' : '').'- '.price($total_debit).'</td>';
		} elseif ($field_key === 't.total_credit') {
			print '<td class="liste_total right bold color-success nowrap">'.($first_col ? $langs->trans("Total").' ' : '').'+ '.price($total_credit).'</td>';
		} elseif ($field_key === 't.nb_operations') {
			print '<td class="liste_total center bold nowrap">'.($first_col ? $langs->trans("Total").' ' : '').$total_ops.'</td>';
		} else {
			print '<td class="liste_total'.($first_col ? ' bold' : '').'">'.($first_col ? $langs->trans("Total") : '').'</td>';
		}
		$first_col = false;
	}
	if (empty($conf->main_checkbox_left_column)) {
		print '<td class="liste_total"></td>';
	}
	print '</tr>'."\n";
}

print '</table>';
print '</div>';
print '</div>';

// Right-side direct PDF reader panel
$pane_title = $active_preview_data !== null ? $active_preview_data['ref'].' — '.$active_preview_data['name'] : '';
$pane_src = $active_preview_data !== null ? $active_preview_data['inline_url'] : 'about:blank';
$pane_dl = $active_preview_data !== null ? $active_preview_data['download_url'] : '#';
print '<aside class="ezc-pdf-pane" id="ezc-pdf-pane" aria-label="'.dol_escape_htmltag($langs->trans("DirectPDFPreview")).'">';
print '<div class="ezc-pdf-pane-header">';
print '<span class="ezc-pdf-pane-title" id="ezc-pdf-pane-title" title="'.dol_escape_htmltag($pane_title).'">'.dol_escape_htmltag($pane_title).'</span>';
print '<div class="ezc-pdf-pane-actions">';
print '<a href="'.dol_escape_htmltag($pane_dl).'" target="_blank" class="button button-small" id="ezc-pdf-pane-newtab" title="'.dol_escape_htmltag($langs->trans("OpenInNewTab")).'">';
print '<span class="fas fa-external-link-alt"></span>';
print '</a>';
print '<button type="button" class="button button-small" id="ezc-pdf-pane-close" title="'.dol_escape_htmltag($langs->trans("ClosePreview")).'">';
print '<span class="fas fa-times"></span>';
print '</button>';
print '</div>';
print '</div>';
print '<iframe class="ezc-pdf-pane-frame" id="ezc-pdf-pane-frame" src="'.dol_escape_htmltag($pane_src).'"></iframe>';
print '</aside>';

print '</div>';
print '</form>';

print '<script>
jQuery(function($) {
	var $split = $("#ezc-list-split");
	var $paneTitle = $("#ezc-pdf-pane-title");
	var $paneNewTab = $("#ezc-pdf-pane-newtab");
	var $paneFrame = $("#ezc-pdf-pane-frame");
	var $previewInput = $("#ezc_preview_id");

	function closePdfPane() {
		$split.removeClass("is-pdf-open");
		$previewInput.val("0");
		$paneFrame.attr("src", "about:blank");
		$("tr.ezc-row-previewing").removeClass("ezc-row-previewing");
	}

	function openPdfPane($el) {
		var recordId = String($el.data("recordId") || "");
		var recordRef = String($el.data("recordRef") || "");
		var pdfName = String($el.data("pdfName") || "");
		var inlineUrl = String($el.data("pdfInline") || "");
		var downloadUrl = String($el.data("pdfDownload") || "");
		if (!inlineUrl) {
			return;
		}
		if ($split.hasClass("is-pdf-open") && $previewInput.val() === recordId) {
			closePdfPane();
			return;
		}
		var titleText = recordRef + " \u2014 " + pdfName;
		$paneTitle.text(titleText).attr("title", titleText);
		$paneNewTab.attr("href", downloadUrl || inlineUrl);
		$paneFrame.attr("src", inlineUrl);
		$previewInput.val(recordId);
		$("tr.ezc-row-previewing").removeClass("ezc-row-previewing");
		$el.closest("tr").addClass("ezc-row-previewing");
		$split.addClass("is-pdf-open");
	}

	$(document).on("click", ".ezc-open-pdf", function(e) {
		e.preventDefault();
		openPdfPane($(this));
	});

	$("#ezc-pdf-pane-close").on("click", function() {
		closePdfPane();
	});
});
</script>';

llxFooter();
$db->close();
