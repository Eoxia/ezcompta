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
 * \file        bankstatement_dashboard.php
 * \ingroup     ezcompta
 * \brief       Annual 12-month dashboard for official bank statements (BankRecord)
 *              Takes into account the company fiscal year start (SOCIETE_FISCAL_MONTH_START).
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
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
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/ezcompta/class/bankrecord.class.php');
dol_include_once('/ezcompta/lib/ezcompta.lib.php');
dol_include_once('/ezcompta/lib/ezcompta_bankstatement.lib.php');

// Security check
if (!$user->hasRight('ezcompta', 'bankrecord', 'read')) {
	accessforbidden();
}

$langs->loadLangs(array("banks", "bills", "compta", "ezcompta@ezcompta", "other"));

$account_id = GETPOSTINT('account_id');
$year = GETPOSTINT('year');

$fiscal_month_start = getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1);

$now = dol_now();
$now_month = (int) dol_print_date($now, '%m');
$now_year = (int) dol_print_date($now, '%Y');
$current_fiscal_year = ($fiscal_month_start > 1 && $now_month >= $fiscal_month_start) ? ($now_year + 1) : $now_year;
if (empty($year)) {
	$year = $current_fiscal_year;
}

// Load only open reconcilable bank accounts (clos = 0 AND rappro = 1)
$reconcilable_accounts = ezcomptaLoadReconcilableAccounts($db);
if (empty($account_id) || !isset($reconcilable_accounts[$account_id])) {
	$account_ids_list = array_keys($reconcilable_accounts);
	$account_id = !empty($account_ids_list) ? (int) $account_ids_list[0] : 0;
}

// Generate the 12 periods of the fiscal year in server timezone; display always uses 'tzserver' so month bounds never shift across days
$fiscal_periods = array();
for ($i = 0; $i < 12; $i++) {
	$cal_month = ($fiscal_month_start + $i - 1) % 12 + 1;
	$cal_year = ($fiscal_month_start > 1 && $cal_month >= $fiscal_month_start) ? ($year - 1) : $year;
	$last_day = (int) date('t', (int) mktime(12, 0, 0, $cal_month, 1, $cal_year));
	$dt_start = dol_mktime(0, 0, 0, $cal_month, 1, $cal_year, 'tzserver');
	$dt_end = dol_mktime(23, 59, 59, $cal_month, $last_day, $cal_year, 'tzserver');
	$key = sprintf('%04d-%02d', $cal_year, $cal_month);
	$month_name = dol_ucfirst($langs->trans("Month".sprintf('%02d', $cal_month))).' '.$cal_year;

	$fiscal_periods[] = array(
		'seq' => $i + 1,
		'key' => $key,
		'cal_month' => $cal_month,
		'cal_year' => $cal_year,
		'dt_start' => $dt_start,
		'dt_end' => $dt_end,
		'month_name' => $month_name,
	);
}

$first_dt = $fiscal_periods[0]['dt_start'];
$last_dt = $fiscal_periods[11]['dt_end'];


/*
 * Actions
 */

// No write actions on overview dashboard


/*
 * View
 */

$fiscal_title = ($fiscal_month_start > 1) ? "Exercice fiscal ".$year." (".dol_print_date($first_dt, 'day', 'tzserver')." au ".dol_print_date($last_dt, 'day', 'tzserver').")" : "Année ".$year;
$title = $langs->trans("BankStatements")." - ".$fiscal_title;
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-ezcompta page-bankstatement');

$dashButtons = '';
if ($user->hasRight('ezcompta', 'bankrecord', 'write')) {
	$dashButtons .= '<a class="btnTitle" href="'.dol_buildpath('/ezcompta/bankstatement_import.php', 1).'?mainmenu=accountancy&fk_bank='.$account_id.'" title="'.$langs->trans("ImportOFXCamt053Title").'">';
	$dashButtons .= '<span class="fas fa-file-import paddingright"></span>'.$langs->trans("ImportOFXCamt053Short");
	$dashButtons .= '</a> ';
}
$dashButtons .= '<a class="btnTitle" href="'.dol_buildpath('/ezcompta/bankstatement_list.php', 1).'?mainmenu=accountancy" title="'.$langs->trans("BankStatements").'">';
$dashButtons .= '<span class="fas fa-list paddingright"></span>'.$langs->trans("BankStatements");
$dashButtons .= '</a>';
print load_fiche_titre($langs->trans("BankStatements").' &mdash; '.$fiscal_title, $dashButtons, 'fa-file-invoice-dollar');

// Navigation & Filters Form
print '<form method="GET" action="'.$_SERVER["PHP_SELF"].'" class="marginbottomonly">';
print '<input type="hidden" name="mainmenu" value="accountancy">';
print '<div class="inline-block paddingright">';
print '<span class="opacitymedium">'.$langs->trans("BankAccount").' : </span>';

// Reconcilable bank account selector
print '<select name="account_id" class="flat" onchange="this.form.submit();">';
foreach ($reconcilable_accounts as $acc_row_id => $acc) {
	print '<option value="'.$acc_row_id.'"'.($acc_row_id == $account_id ? ' selected' : '').'>'.dol_escape_htmltag($acc->display_name).'</option>';
}
print '</select>';
print '</div>';

// Fiscal Year selector
print '<div class="inline-block paddingright">';
print '<span class="opacitymedium">'.$langs->trans("FiscalYear").' : </span>';
print '<select name="year" class="flat" onchange="this.form.submit();">';
for ($y = $current_fiscal_year + 1; $y >= 2022; $y--) {
	if ($fiscal_month_start > 1) {
		$f_start = dol_mktime(0, 0, 0, $fiscal_month_start, 1, $y - 1, 'tzserver');
		$end_month = ($fiscal_month_start == 1) ? 12 : ($fiscal_month_start - 1);
		$end_day = (int) date('t', (int) mktime(12, 0, 0, $end_month, 1, $y));
		$f_end = dol_mktime(23, 59, 59, $end_month, $end_day, $y, 'tzserver');
		$label_y = 'Exercice '.$y.' ('.dol_print_date($f_start, 'day', 'tzserver').' au '.dol_print_date($f_end, 'day', 'tzserver').')';
	} else {
		$label_y = 'Année '.$y;
	}
	print '<option value="'.$y.'"'.($y == $year ? ' selected' : '').'>'.$label_y.'</option>';
}
print '</select>';
print '</div>';

print '<input type="submit" class="button button-small" value="'.$langs->trans("Search").'">';
print '<div class="clearboth"></div>';
print '</form>';


// Top Matrix Overview across all open reconcilable bank accounts
ezcomptaRenderMonthlyMatrix($db, $langs, $reconcilable_accounts, $fiscal_periods, $year, $account_id);

// End of page
llxFooter();
$db->close();
