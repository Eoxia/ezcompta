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
 * \file        bankstatement_card.php
 * \ingroup     ezcompta
 * \brief       Bank statement card and operations line management (BankRecord & BankRecordLine)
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
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formactions.class.php';
if (isModEnabled('category')) {
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
}
dol_include_once('/ezcompta/class/bankrecord.class.php');
dol_include_once('/ezcompta/class/bankrecordline.class.php');
dol_include_once('/ezcompta/lib/ezcompta_bankstatement.lib.php');

// Security check
if (!$user->hasRight('ezcompta', 'bankrecord', 'read')) {
	accessforbidden();
}

$langs->loadLangs(array("banks", "bills", "categories", "compta", "ezcompta@ezcompta", "other"));

$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$lineid = GETPOSTINT('lineid');

$can_edit = $user->hasRight('ezcompta', 'bankrecord', 'write');
$can_validate = $user->hasRight('ezcompta', 'bankrecord', 'validate');
$can_lock = $user->hasRight('ezcompta', 'bankrecord', 'lock');
$can_delete = $user->hasRight('ezcompta', 'bankrecord', 'delete');
$allow_manual_lines = getDolGlobalInt('EZCOMPTA_BANKSTATEMENT_ALLOW_MANUAL_LINES', 0);

$object = new BankRecord($db);
$upload_dir = '';
$is_locked = false;
$permissiontoadd = $can_edit;
$permtoedit = $can_edit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
if (!$sortorder) {
	$sortorder = "ASC";
}
if (!$sortfield) {
	$sortfield = "name";
}
if ($action != 'create' && $action != 'add') {
	if ($id > 0 || !empty($ref)) {
		$res = $object->fetch($id, $ref);
		if ($res <= 0) {
			accessforbidden($langs->trans("RecordNotFound"));
		}
		$is_locked = $object->isLocked();
		$permissiontoadd = ($can_edit && !$is_locked);
		$permtoedit = ($can_edit && !$is_locked);
		$upload_dir = $conf->bank->dir_output.'/'.$object->fk_bank.'/statement/'.$object->id;
	} else {
		accessforbidden();
	}
}


/*
 * Actions
 */

// Action: Export statement lines as CSV
if ($action == 'export_csv' && !empty($object->id)) {
	$object->fetch_lines();
	$filename = dol_sanitizeFileName($object->ref.'_operations.csv');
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
			$langs->transnoentitiesnoconv("Date"),
			$langs->transnoentitiesnoconv("ValueDate"),
			$langs->transnoentitiesnoconv("Label"),
			$langs->transnoentitiesnoconv("IsoRef"),
			$langs->transnoentitiesnoconv("Debit"),
			$langs->transnoentitiesnoconv("Credit"),
		), $delimiter);

		foreach ($object->lines as $line) {
			/** @var BankRecordLine $line */
			$originInfo = ezcomptaGetBankLineOriginInfo($line, $langs);
			$ref_iso = !empty($line->end_to_end_id) ? $line->end_to_end_id : (!empty($line->acct_svcr_ref) ? $line->acct_svcr_ref : (!empty($line->fitid) ? $line->fitid : (!empty($line->check_number) ? $line->check_number : '')));
			$label_full = (string) $line->label;
			if (!empty($line->note) && $line->note != $line->label) {
				$label_full .= ' - '.$line->note;
			}
			$label_full = (string) preg_replace("/[\r\n]+/", ' ', $label_full);
			$deb = ($line->amount < 0) ? number_format(abs((float) $line->amount), 2, ',', '') : '';
			$crd = ($line->amount > 0) ? number_format((float) $line->amount, 2, ',', '') : '';
			fputcsv($out, array(
				(int) $line->id,
				$originInfo['label'],
				dol_print_date($line->bdate, '%d/%m/%Y'),
				dol_print_date($line->vdate, '%d/%m/%Y'),
				$label_full,
				$ref_iso,
				$deb,
				$crd,
			), $delimiter);
		}
		fclose($out);
	}
	$db->close();
	exit;
}

// Standard Dolibarr file upload / delete / link actions
if (!empty($object->id) && !empty($upload_dir)) {
	$isFileWriteReq = (GETPOST('sendit', 'alpha') || GETPOST('linkit', 'restricthtml') || in_array($action, array('deletefile', 'confirm_deletefile', 'renamefile'), true) || ($action == 'confirm_updateline' && GETPOST('save', 'alpha') && GETPOST('link', 'alpha')));
	if ($is_locked && $isFileWriteReq) {
		setEventMessages($langs->trans("ErrorBankStatementLockedCannotModifyFiles"), null, 'errors');
		header("Location: ".$_SERVER['PHP_SELF'].'?mainmenu=accountancy&id='.$object->id);
		exit;
	}
	if (!$is_locked) {
		$backtopage = $_SERVER['PHP_SELF'].'?mainmenu=accountancy&id='.$object->id;
		include DOL_DOCUMENT_ROOT.'/core/actions_linkedfiles.inc.php';

		if (GETPOST('sendit', 'alpha') || ($action == 'confirm_deletefile' && $confirm == 'yes')) {
			$object->syncLastMainDoc($upload_dir, $user);
		}
	}
}

// Action: Add statement (Creation)
if ($action == 'add' && $can_edit) {
	$object->ref = trim(GETPOST('ref', 'alpha'));
	$object->ref_ext = trim(GETPOST('ref_ext', 'alpha'));
	$object->fk_bank = GETPOSTINT('fk_bank');
	$object->dt_from = GETPOSTDATE('dt_from', '12:00:00', 'tzuserrel');
	$object->dt_to = GETPOSTDATE('dt_to', '12:00:00', 'tzuserrel');
	$op_bal = GETPOST('opening_balance', 'alpha');
	$cl_bal = GETPOST('closing_balance', 'alpha');
	$tot_deb = GETPOST('total_debit', 'alpha');
	$tot_crd = GETPOST('total_credit', 'alpha');
	$nb_op = GETPOST('nb_operations', 'alpha');

	$object->opening_balance = ($op_bal !== '' ? (float) price2num($op_bal) : null);
	$object->closing_balance = ($cl_bal !== '' ? (float) price2num($cl_bal) : null);
	$object->total_debit = ($tot_deb !== '' ? (float) price2num($tot_deb) : null);
	$object->total_credit = ($tot_crd !== '' ? (float) price2num($tot_crd) : null);
	$object->nb_operations = ($nb_op !== '' ? GETPOSTINT('nb_operations') : null);
	$object->note_public = GETPOST('note_public', 'restricthtml');
	$object->note_private = GETPOST('note_private', 'restricthtml');

	$addon = getDolGlobalString('EZCOMPTA_BANKSTATEMENT_ADDON', 'mod_bankstatement_bankomatik');
	if (empty($object->ref) || $object->ref == '(PROV)') {
		if ($addon == 'mod_bankstatement_bankanarchie' || $addon == 'mod_bankstatement_free') {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Ref")), null, 'errors');
			$action = 'create';
		} else {
			$newref = $object->getNextNumRef();
			if ($newref !== -1 && !empty($newref)) {
				$object->ref = $newref;
			}
		}
	}

	if (empty($object->ref) && $action != 'create') {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Ref")), null, 'errors');
		$action = 'create';
	} elseif (empty($object->fk_bank) && $action != 'create') {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("BankAccount")), null, 'errors');
		$action = 'create';
	} else {
		$res = $object->create($user);
		if ($res > 0) {
			if (isModEnabled('category')) {
				$categories = array_map('intval', GETPOST('categories', 'array:int'));
				$object->setCategories($categories);
			}
			if (!empty($object->nb_operations) && $object->nb_operations > 0) {
				for ($i = 1; $i <= $object->nb_operations; $i++) {
					$default_date = !empty($object->dt_from) ? $object->dt_from : dol_now();
					$object->addline(
						$default_date,
						$default_date,
						0.0,
						$langs->trans("Operation").' '.$i,
						'EUR',
						0.0,
						null,
						null,
						null,
						null,
						null,
						null,
						null,
						null,
						null,
						null,
						null,
						null,
						null,
						0,
						null,
						null,
						1
					);
				}
			}
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
			header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
			exit;
		} else {
			setEventMessages($object->error, $object->errors, 'errors');
			$action = 'create';
		}
	}
}

// Action: Auto-link existing imported lines from llx_bank_import
if ($action == 'auto_link' && $can_edit && $object->status == BankRecord::STATUS_DRAFT) {
	$nb_linked = $object->auto_link_lines();
	if ($nb_linked >= 0) {
		if ($nb_linked > 0) {
			$object->prepareActionMessage('EZCOMPTA_BANKRECORD_AUTOLINK', null, $langs->transnoentities("LinesLinkedCount", (string) $nb_linked));
			$object->call_trigger('EZCOMPTA_BANKRECORD_AUTOLINK', $user);
		}
		setEventMessages($langs->trans("LinesLinkedCount", (string) $nb_linked), null, 'mesgs');
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
	exit;
}

// Action: Validate statement
if ($action == 'confirm_validate' && $confirm == 'yes' && $can_validate && !$is_locked) {
	$res = $object->validate($user);
	if ($res > 0) {
		setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
	exit;
}

// Action: Lock statement (permanent)
if ($action == 'confirm_lock' && $confirm == 'yes' && $can_lock) {
	$res = $object->lock($user);
	if ($res > 0) {
		setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
	exit;
}

// Action: Update tags/categories (remains unlocked for classification)
if ($action == 'update_tags' && $can_edit && isModEnabled('category')) {
	$categories = array_map('intval', GETPOST('categories', 'array:int'));
	$resTag = $object->setCategories($categories);
	if ($resTag >= 0) {
		setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
	exit;
}

// Action: Reopen statement
if ($action == 'confirm_reopen' && $confirm == 'yes' && $can_validate) {
	$res = $object->reopen($user);
	if ($res > 0) {
		setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
	exit;
}

// Action: Delete statement
if ($action == 'confirm_delete' && $confirm == 'yes' && $can_delete) {
	$res = $object->delete($user);
	if ($res > 0) {
		setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
		header("Location: ".dol_buildpath('/ezcompta/bankstatement_list.php', 1));
		exit;
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
}

// Action: Update header
if ($action == 'update_header' && $can_edit && $object->status == BankRecord::STATUS_DRAFT) {
	$object->ref = trim(GETPOST('ref', 'alpha'));
	$object->ref_ext = trim(GETPOST('ref_ext', 'alpha'));
	$object->dt_from = GETPOSTDATE('dt_from', '12:00:00', 'tzuserrel');
	$object->dt_to = GETPOSTDATE('dt_to', '12:00:00', 'tzuserrel');
	$op_bal = GETPOST('opening_balance', 'alpha');
	$cl_bal = GETPOST('closing_balance', 'alpha');
	$tot_deb = GETPOST('total_debit', 'alpha');
	$tot_crd = GETPOST('total_credit', 'alpha');
	$nb_op = GETPOST('nb_operations', 'alpha');

	$object->opening_balance = ($op_bal !== '' ? (float) price2num($op_bal) : null);
	$object->closing_balance = ($cl_bal !== '' ? (float) price2num($cl_bal) : null);
	$object->total_debit = ($tot_deb !== '' ? (float) price2num($tot_deb) : null);
	$object->total_credit = ($tot_crd !== '' ? (float) price2num($tot_crd) : null);
	$object->nb_operations = ($nb_op !== '' ? GETPOSTINT('nb_operations') : null);
	$object->note_public = GETPOST('note_public', 'restricthtml');
	$object->note_private = GETPOST('note_private', 'restricthtml');

	$res = $object->update($user);
	if ($res > 0) {
		if (isModEnabled('category')) {
			$categories = array_map('intval', GETPOST('categories', 'array:int'));
			$object->setCategories($categories);
		}
		setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
	exit;
}

// Action: Add line
if ($action == 'addline' && $can_edit && $object->status == BankRecord::STATUS_DRAFT && !empty($allow_manual_lines)) {
	$bdate = GETPOSTDATE('bdate', '12:00:00', 'tzuserrel');
	$vdate = GETPOSTDATE('vdate', '12:00:00', 'tzuserrel');
	if (empty($bdate)) {
		$bdate = dol_now();
	}
	if (empty($vdate)) {
		$vdate = $bdate;
	}
	$label = trim(GETPOST('label', 'restricthtml'));
	$deb_str = GETPOST('amount_debit', 'alpha');
	$crd_str = GETPOST('amount_credit', 'alpha');
	$amount_debit = price2num($deb_str);
	$amount_credit = price2num($crd_str);
	$amount = 0.0;
	if (!empty($amount_credit) && $amount_credit > 0) {
		$amount = (float) $amount_credit;
	} elseif (!empty($amount_debit) && $amount_debit > 0) {
		$amount = -(float) $amount_debit;
	}

	$end_to_end_id = trim(GETPOST('end_to_end_id', 'alpha'));
	$counterparty_name = trim(GETPOST('counterparty_name', 'restricthtml'));
	$fk_soc = GETPOSTINT('fk_soc');
	$line_status = GETPOSTINT('status');

	if (empty($label)) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Label")), null, 'errors');
	} else {
		$res = $object->addline(
			$bdate,
			$vdate,
			$amount,
			$label,
			'EUR',
			0.0,
			$end_to_end_id ? $end_to_end_id : null,
			null,
			null,
			null,
			$counterparty_name ? $counterparty_name : null,
			null,
			null,
			null,
			null,
			null,
			null,
			$fk_soc > 0 ? $fk_soc : null,
			null,
			$line_status
		);
		if ($res > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
			header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
			exit;
		} else {
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}
}

// Action: Update line
if ($action == 'updateline' && $can_edit && $object->status == BankRecord::STATUS_DRAFT) {
	$bdate = GETPOSTDATE('bdate', '12:00:00', 'tzuserrel');
	$vdate = GETPOSTDATE('vdate', '12:00:00', 'tzuserrel');
	$label = trim(GETPOST('label', 'restricthtml'));
	$deb_str = GETPOST('amount_debit', 'alpha');
	$crd_str = GETPOST('amount_credit', 'alpha');
	$amount_debit = price2num($deb_str);
	$amount_credit = price2num($crd_str);
	$amount = 0.0;
	if (!empty($amount_credit) && $amount_credit > 0) {
		$amount = (float) $amount_credit;
	} elseif (!empty($amount_debit) && $amount_debit > 0) {
		$amount = -(float) $amount_debit;
	}

	$end_to_end_id = trim(GETPOST('end_to_end_id', 'alpha'));
	$counterparty_name = trim(GETPOST('counterparty_name', 'restricthtml'));
	$fk_soc = GETPOSTINT('fk_soc');
	$line_status = GETPOSTINT('status');

	if (empty($label)) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Label")), null, 'errors');
	} elseif (empty($amount)) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentities("Amount")), null, 'errors');
	} else {
		$res = $object->updateline(
			$lineid,
			$bdate,
			$vdate,
			$amount,
			$label,
			'EUR',
			0.0,
			$end_to_end_id ? $end_to_end_id : null,
			null,
			null,
			null,
			$counterparty_name ? $counterparty_name : null,
			null,
			null,
			null,
			null,
			null,
			null,
			$fk_soc > 0 ? $fk_soc : null,
			null,
			$line_status
		);
		if ($res > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
			header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
			exit;
		} else {
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}
}

// Action: Delete line
if ($action == 'confirm_deleteline' && $confirm == 'yes' && $can_delete && $lineid > 0 && $object->status == BankRecord::STATUS_DRAFT && (!empty($allow_manual_lines) || count($object->lines) > (int) $object->nb_operations)) {
	$res = $object->deleteline($user, $lineid);
	if ($res > 0) {
		setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
	header("Location: ".$_SERVER["PHP_SELF"]."?mainmenu=accountancy&id=".$object->id);
	exit;
}


/*
 * View
 */

$form = new Form($db);
$formfile = new FormFile($db);

if ($action == 'create') {
	$title = $langs->trans("NewBankStatement");
	llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-ezcompta page-bankstatement-card');

	print load_fiche_titre($title, '', 'fa-file-invoice-dollar');

	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="add">';

	print dol_get_fiche_head(array(), '');

	print '<table class="border centpercent tableforfield">';

	// Reference
	$addon = getDolGlobalString('EZCOMPTA_BANKSTATEMENT_ADDON', 'mod_bankstatement_bankomatik');
	if ($addon == 'mod_bankstatement_bankanarchie' || $addon == 'mod_bankstatement_free') {
		print '<tr><td class="titlefieldfield required">'.$langs->trans("Ref").'</td><td><input type="text" name="ref" class="minwidth200" placeholder="ex: 2026-10 ou 010" required></td></tr>';
	} else {
		$nextref = $object->getNextNumRef();
		if ($nextref == -1 || empty($nextref)) {
			$nextref = '(PROV)';
		}
		print '<tr><td class="titlefieldfield required">'.$langs->trans("Ref").'</td><td><input type="text" name="ref" class="minwidth200" value="'.dol_escape_htmltag($nextref).'"></td></tr>';
	}

	// External bank reference
	print '<tr><td>'.$langs->trans("BankStatementRefExt").'</td><td><input type="text" name="ref_ext" class="minwidth200" placeholder="ex: Relev&eacute; 2026-07"></td></tr>';

	// Bank account
	$prefill_fk_bank = GETPOSTINT('fk_bank');
	print '<tr><td class="required">'.$langs->trans("BankAccount").'</td><td>';
	print '<select name="fk_bank" class="flat" required>';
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
			$sel = ($prefill_fk_bank > 0 && $prefill_fk_bank == $acc->rowid) ? ' selected' : '';
			print '<option value="'.$acc->rowid.'"'.$sel.'>'.dol_escape_htmltag($acc_txt).'</option>';
		}
	}
	print '</select>';
	print '</td></tr>';

	// Period
	$prefill_dt_from = GETPOSTDATE('dt_from', '12:00:00', 'tzuserrel');
	if (empty($prefill_dt_from)) {
		$prefill_dt_from = dol_now();
	}
	$prefill_dt_to = GETPOSTDATE('dt_to', '12:00:00', 'tzuserrel');
	if (empty($prefill_dt_to)) {
		$prefill_dt_to = dol_now();
	}
	print '<tr><td>'.$langs->trans("Period").'</td><td>';
	print $form->selectDate($prefill_dt_from, 'dt_from').' '.$langs->trans("To").' '.$form->selectDate($prefill_dt_to, 'dt_to');
	print '</td></tr>';

	$create_prev_stmt = null;
	$create_next_stmt = null;
	if ($prefill_fk_bank > 0) {
		$probe = new BankRecord($db);
		$probe->fk_bank = $prefill_fk_bank;
		$probe->dt_from = $prefill_dt_from;
		$probe->dt_to = $prefill_dt_to;
		$create_prev_stmt = $probe->fetchPreviousStatement();
		$create_next_stmt = $probe->fetchNextStatement();
	}
	$prefill_opening = ($create_prev_stmt !== null && $create_prev_stmt->closing_balance !== null) ? price2num($create_prev_stmt->closing_balance) : '';
	$prefill_closing = ($create_next_stmt !== null && $create_next_stmt->opening_balance !== null) ? price2num($create_next_stmt->opening_balance) : '';

	// Opening Balance
	print '<tr><td>'.$langs->trans("InitialBalance").'</td><td><input type="text" name="opening_balance" class="width100 right" placeholder="0.00" value="'.dol_escape_htmltag((string) $prefill_opening).'"> €';
	if ($create_prev_stmt !== null) {
		print ' <span class="marginleftonly">'.$langs->trans("PreviousStatementContinuity").' : '.ezcomptaFormatContinuityHtml($create_prev_stmt, $create_prev_stmt->closing_balance, ($prefill_opening !== '' ? (float) $prefill_opening : null), 'NoPreviousStatement', 'opening_balance').'</span>';
	}
	print '</td></tr>';

	// Ending Balance
	print '<tr><td>'.$langs->trans("EndingBalance").'</td><td><input type="text" name="closing_balance" class="width100 right" placeholder="0.00" value="'.dol_escape_htmltag((string) $prefill_closing).'"> €';
	if ($create_next_stmt !== null) {
		print ' <span class="marginleftonly">'.$langs->trans("NextStatementContinuity").' : '.ezcomptaFormatContinuityHtml($create_next_stmt, $create_next_stmt->opening_balance, ($prefill_closing !== '' ? (float) $prefill_closing : null), 'NoNextStatement', 'closing_balance').'</span>';
	}
	print '</td></tr>';

	// Total Debit
	print '<tr><td>'.$langs->trans("TotalDebit").'</td><td><input type="text" name="total_debit" class="width100 right" placeholder="0.00"> €</td></tr>';

	// Total Credit
	print '<tr><td>'.$langs->trans("TotalCredit").'</td><td><input type="text" name="total_credit" class="width100 right" placeholder="0.00"> €</td></tr>';

	// Nb operations
	print '<tr><td>'.$langs->trans("NbOfOperations").'</td><td><input type="number" name="nb_operations" class="width100" placeholder="0"></td></tr>';

	// Tags / Categories
	if (isModEnabled('category')) {
		print '<tr><td>'.$langs->trans("Categories").'</td><td>';
		print $form->selectCategories('bankrecord', 'categories', $object);
		print '</td></tr>';
	}

	// Public Note
	print '<tr><td>'.$langs->trans("NotePublic").'</td><td>';
	print '<textarea name="note_public" class="centpercent" rows="3"></textarea>';
	print '</td></tr>';

	// Private Note
	print '<tr><td>'.$langs->trans("NotePrivate").'</td><td>';
	print '<textarea name="note_private" class="centpercent" rows="3"></textarea>';
	print '</td></tr>';

	print '</table>';

	print dol_get_fiche_end();

	print '<div class="center">';
	print '<input type="submit" class="button button-save" value="'.$langs->trans("Create").'"> ';
	print '<a href="'.dol_buildpath('/ezcompta/bankstatement_list.php', 1).'?mainmenu=accountancy" class="button button-cancel">'.$langs->trans("Cancel").'</a>';
	print '</div>';

	print '</form>';

	llxFooter();
	$db->close();
	exit;
}

$object->fetch_lines();

// If nb_operations is defined: generate initial template lines or complete up to nb_operations if manual lines disabled
if ($can_edit && $object->status == BankRecord::STATUS_DRAFT && !empty($object->nb_operations) && $object->nb_operations > 0) {
	$nb_existing = count($object->lines);
	if ($nb_existing == 0 || (empty($allow_manual_lines) && $nb_existing < (int) $object->nb_operations)) {
		for ($i = $nb_existing + 1; $i <= (int) $object->nb_operations; $i++) {
			$default_date = !empty($object->dt_from) ? $object->dt_from : dol_now();
			$object->addline(
				$default_date,
				$default_date,
				0.0,
				$langs->trans("Operation").' '.$i
			);
		}
		$object->fetch_lines();
	}
}

$stats = $object->getCalculatedStats();

$num_lines = count($object->lines);
$lines_count_matches = ($object->nb_operations === null || $object->nb_operations === '' || (int) $object->nb_operations <= 0 || $num_lines == (int) $object->nb_operations);
$warn_msg = $langs->trans("WarningLinesCountMustMatchNbOperations", $num_lines, (int) $object->nb_operations);

// Locate PDF document if any
$pdf_file_path = null;
$pdf_file_name = null;
$dir_statement = $conf->bank->dir_output.'/'.$object->fk_bank.'/statement/'.$object->id;
if (!empty($object->last_main_doc) && file_exists($conf->bank->dir_output.'/'.$object->last_main_doc)) {
	$pdf_file_path = $conf->bank->dir_output.'/'.$object->last_main_doc;
	$pdf_file_name = basename($pdf_file_path);
} elseif (is_dir($dir_statement)) {
	$files = glob($dir_statement.'/*.pdf');
	if (!empty($files)) {
		$pdf_file_path = end($files);
		$pdf_file_name = basename($pdf_file_path);
	}
}

$title = $langs->trans("BankStatement")." - ".dol_escape_htmltag($object->ref);
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-ezcompta page-bankstatement-card');

$validate_block_msg = '';
if (!$lines_count_matches) {
	$validate_block_msg = $warn_msg;
} elseif ($object->opening_balance === null || $object->closing_balance === null) {
	$validate_block_msg = $langs->trans("ErrorBalancesRequiredToValidate");
} elseif (abs((float) $stats['gap']) >= 0.001) {
	$validate_block_msg = $langs->trans("ErrorBalanceGapMustBeZero", price($stats['gap']));
}

// Confirmation modals
if ($action == 'validate' && $can_validate && $object->status == BankRecord::STATUS_DRAFT) {
	if ($validate_block_msg !== '') {
		setEventMessages($validate_block_msg, null, 'warnings');
	} else {
		print $form->formconfirm($_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id, $langs->trans('Validate'), $langs->trans('ConfirmValidateBankStatement'), 'confirm_validate', '', 0, 1);
	}
} elseif ($action == 'lock' && $can_lock && !$is_locked) {
	print $form->formconfirm($_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id, $langs->trans('LockStatement'), $langs->trans('ConfirmLockBankStatement'), 'confirm_lock', '', 0, 1);
} elseif ($action == 'reopen' && $can_validate && $object->status == BankRecord::STATUS_VALIDATED) {
	print $form->formconfirm($_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id, $langs->trans('ReOpen'), $langs->trans('ConfirmReopenBankStatement'), 'confirm_reopen', '', 0, 1);
} elseif ($action == 'delete' && $can_delete && !$is_locked) {
	print $form->formconfirm($_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id, $langs->trans('DeleteBankStatement'), $langs->trans('ConfirmDeleteObject'), 'confirm_delete', '', 0, 1);
} elseif ($action == 'ask_deleteline' && $object->status == BankRecord::STATUS_DRAFT) {
	print $form->formconfirm($_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&lineid='.$lineid, $langs->trans('DeleteLine'), $langs->trans('ConfirmDeleteLine'), 'confirm_deleteline', '', 0, 1);
}

$head = bankstatementPrepareHead($object);
print dol_get_fiche_head($head, 'card', $langs->trans("BankStatement"), -1, 'fa-file-invoice-dollar');

$linkback = '<a href="'.dol_buildpath('/ezcompta/bankstatement_list.php', 1).'?mainmenu=accountancy">'.$langs->trans("BackToList").'</a>';
$morehtmlref = '<div class="refidno">';
$account = new Account($db);
if ($object->fk_bank > 0 && $account->fetch($object->fk_bank) > 0) {
	$morehtmlref .= $langs->trans("BankAccount").' : '.ezcomptaFormatBankAccountLink($account);
}
if (!empty($object->dt_from) && !empty($object->dt_to)) {
	$morehtmlref .= ' &mdash; <span class="opacitymedium">'.dol_print_date($object->dt_from, 'day').' '.$langs->trans("To").' '.dol_print_date($object->dt_to, 'day').'</span>';
}
if (!empty($object->ref_ext)) {
	$morehtmlref .= '<br><span class="opacitymedium">'.$langs->trans("BankStatementRefExt").' : <b>'.dol_escape_htmltag($object->ref_ext).'</b></span>';
}
$morehtmlref .= '</div>';

dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);

// Check continuity with previous & next statements & out-of-period lines
$prev_statement = $object->fetchPreviousStatement();
$next_statement = $object->fetchNextStatement();
$dt_from_ymd = !empty($object->dt_from) ? dol_print_date($object->dt_from, '%Y-%m-%d') : '';
$dt_to_ymd = !empty($object->dt_to) ? dol_print_date($object->dt_to, '%Y-%m-%d') : '';
$out_of_period_count = 0;
foreach ($object->lines as $line_chk) {
	$bdate_ymd = !empty($line_chk->bdate) ? dol_print_date($line_chk->bdate, '%Y-%m-%d') : '';
	if ($bdate_ymd !== '' && (($dt_from_ymd !== '' && $bdate_ymd < $dt_from_ymd) || ($dt_to_ymd !== '' && $bdate_ymd > $dt_to_ymd))) {
		$out_of_period_count++;
	}
}

// Statement balances summary
print '<div class="underbanner clearboth"></div>';

if ($action == 'edit_header' && $can_edit && $object->status == BankRecord::STATUS_DRAFT) {
	// Edit header form
	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update_header">';

	print '<table class="border centpercent tableforfield">';
	print '<tr><td class="titlefieldfield">'.$langs->trans("Ref").'</td><td><input type="text" name="ref" value="'.dol_escape_htmltag($object->ref).'" required></td></tr>';
	print '<tr><td>'.$langs->trans("BankStatementRefExt").'</td><td><input type="text" name="ref_ext" value="'.dol_escape_htmltag((string) $object->ref_ext).'" class="minwidth200"></td></tr>';
	print '<tr><td>'.$langs->trans("Period").'</td><td>';
	print $form->selectDate($object->dt_from, 'dt_from').' '.$langs->trans("To").' '.$form->selectDate($object->dt_to, 'dt_to');
	print '</td></tr>';
	print '<tr><td>'.$langs->trans("InitialBalance").'</td><td><input type="text" name="opening_balance" value="'.price2num($object->opening_balance).'" class="width100 right"> €';
	print ' <span class="marginleftonly">'.$langs->trans("PreviousStatementContinuity").' : '.ezcomptaFormatContinuityHtml($prev_statement, ($prev_statement !== null ? $prev_statement->closing_balance : null), $object->opening_balance, 'NoPreviousStatement', 'opening_balance').'</span>';
	print '</td></tr>';
	print '<tr><td>'.$langs->trans("EndingBalance").'</td><td><input type="text" name="closing_balance" value="'.price2num($object->closing_balance).'" class="width100 right"> €';
	print ' <span class="marginleftonly">'.$langs->trans("NextStatementContinuity").' : '.ezcomptaFormatContinuityHtml($next_statement, ($next_statement !== null ? $next_statement->opening_balance : null), $object->closing_balance, 'NoNextStatement', 'closing_balance').'</span>';
	print '</td></tr>';
	print '<tr><td>'.$langs->trans("TotalDebit").'</td><td><input type="text" name="total_debit" value="'.price2num($object->total_debit).'" class="width100 right"> €</td></tr>';
	print '<tr><td>'.$langs->trans("TotalCredit").'</td><td><input type="text" name="total_credit" value="'.price2num($object->total_credit).'" class="width100 right"> €</td></tr>';
	print '<tr><td>'.$langs->trans("NbOfOperations").'</td><td><input type="number" name="nb_operations" value="'.($object->nb_operations !== null ? (int) $object->nb_operations : '').'" class="width100"></td></tr>';
	if (isModEnabled('category')) {
		print '<tr><td>'.$langs->trans("Categories").'</td><td>'.$form->selectCategories('bankrecord', 'categories', $object).'</td></tr>';
	}
	print '<tr><td>'.$langs->trans("NotePublic").'</td><td><textarea name="note_public" class="centpercent" rows="3">'.dol_escape_htmltag($object->note_public).'</textarea></td></tr>';
	print '<tr><td>'.$langs->trans("NotePrivate").'</td><td><textarea name="note_private" class="centpercent" rows="3">'.dol_escape_htmltag($object->note_private).'</textarea></td></tr>';
	print '</table>';

	print '<div class="center marginbottomonly margintoponly">';
	print '<input type="submit" class="button button-save" value="'.$langs->trans("Save").'"> ';
	print '<a href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'" class="button button-cancel">'.$langs->trans("Cancel").'</a>';
	print '</div>';
	print '</form>';
} else {
	$calc_crd = isset($stats['calculated_credit']) ? (float) $stats['calculated_credit'] : 0.0;
	$calc_deb = isset($stats['calculated_debit']) ? (float) $stats['calculated_debit'] : 0.0;
	$calc_ops = !empty($stats['nb_operations']) ? (int) $stats['nb_operations'] : 0;
	$nb_reconciled = !empty($stats['nb_reconciled']) ? (int) $stats['nb_reconciled'] : 0;
	$remaining_amt = isset($stats['remaining_amount']) ? (float) $stats['remaining_amount'] : 0.0;

	// Display header
	print '<div class="fichecenter">';
	print '<div class="fichehalfleft">';
	print '<div class="underrefbanner clearboth"></div>';
	print '<table class="border centpercent tableforfield">';

	// Opening Balance + Continuity with previous statement
	print '<tr><td class="titlefieldfield">'.$langs->trans("InitialBalance").'</td><td class="right nowrap">';
	if ($object->opening_balance !== null) {
		print '<span class="bold">'.price($object->opening_balance).'</span>';
	} else {
		print '<span class="opacitymedium">&mdash;</span>';
	}
	print '</td></tr>';

	print '<tr><td>'.$langs->trans("PreviousStatementContinuity").'</td><td class="right nowrap">';
	print ezcomptaFormatContinuityHtml($prev_statement, ($prev_statement !== null ? $prev_statement->closing_balance : null), $object->opening_balance, 'NoPreviousStatement');
	print '</td></tr>';

	// Closing Balance
	print '<tr><td>'.$langs->trans("EndingBalance").'</td><td class="right nowrap">';
	if ($object->closing_balance !== null) {
		print '<span class="bold">'.price($object->closing_balance).'</span>';
		if (!empty($stats['calculated_end_balance'])) {
			print '<div class="opacitymedium font-small">('.$langs->trans("CalculatedFromLines").' : '.price($stats['calculated_end_balance']).')</div>';
		}
	} else {
		print '<span class="opacitymedium">&mdash;</span>';
	}
	print '</td></tr>';

	print '<tr><td>'.$langs->trans("NextStatementContinuity").'</td><td class="right nowrap">';
	print ezcomptaFormatContinuityHtml($next_statement, ($next_statement !== null ? $next_statement->opening_balance : null), $object->closing_balance, 'NoNextStatement');
	print '</td></tr>';

	// Gap
	print '<tr><td>'.$langs->trans("BalanceGap").'</td><td class="right nowrap">';
	$gap = isset($stats['gap']) ? $stats['gap'] : 0.0;
	if (abs($gap) < 0.001) {
		print '<span class="badge badge-status4 bold"><span class="fas fa-check paddingright"></span>0,00 €</span>';
	} else {
		print '<span class="badge badge-status8 bold" title="'.$langs->trans("BalanceGap").'"><span class="fas fa-exclamation-triangle paddingright"></span>'.price($gap).'</span>';
	}
	print '</td></tr>';

	// Tags / Categories (remains unlocked even when statement is locked)
	if (isModEnabled('category')) {
		print '<tr><td class="valignmiddle">'.$langs->trans("Categories").'</td><td>';
		if ($action == 'edit_tags' && $can_edit) {
			print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'" class="inline-block">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="update_tags">';
			print $form->selectCategories('bankrecord', 'categories', $object);
			print ' <input type="submit" class="button button-save button-small" value="'.$langs->trans("Save").'">';
			print ' <a class="button button-cancel button-small" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'">'.$langs->trans("Cancel").'</a>';
			print '</form>';
		} else {
			print $form->showCategories($object->id, 'bankrecord', 1);
			if ($can_edit) {
				print ' <a class="editfielda" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=edit_tags&token='.newToken().'" title="'.dol_escape_htmltag($langs->trans("Edit")).'">'.img_picto($langs->trans("Edit"), 'edit').'</a>';
			}
		}
		print '</td></tr>';
	}

	print '</table>';
	print '</div>';

	print '<div class="fichehalfright">';
	print '<div class="underrefbanner clearboth"></div>';
	print '<table class="border centpercent tableforfield">';

	// Reconciliation progress
	print '<tr><td class="titlefieldfield">'.$langs->trans("ReconciliationProgress").'</td><td class="right nowrap">';
	$rec_badge = ($calc_ops > 0 && $nb_reconciled == $calc_ops) ? 'badge-status4' : ($nb_reconciled > 0 ? 'badge-warning' : 'badge-status0');
	print '<span class="badge '.$rec_badge.' bold">'.$langs->trans("ReconciledLinesCount", (string) $nb_reconciled, (string) $calc_ops).'</span>';
	if ($calc_ops > $nb_reconciled) {
		print '<div class="opacitymedium font-small">'.$langs->trans("RemainingAmountToReconcile", price($remaining_amt)).'</div>';
	}
	print '</td></tr>';

	// Operations count
	print '<tr><td>'.$langs->trans("NbOfOperations").'</td><td class="right nowrap">';
	$pdf_ops = $object->nb_operations;
	if ($pdf_ops !== null && $pdf_ops > 0) {
		$ops_badge = ($calc_ops == $pdf_ops) ? 'badge-status4' : 'badge-warning';
		print '<span class="badge '.$ops_badge.' bold">'.$calc_ops.' / '.$pdf_ops.'</span>';
	} else {
		print '<b>'.$calc_ops.' op.</b> <span class="opacitymedium font-small">('.$langs->trans("ExpectedOperationsNotSet").')</span>';
	}
	print '</td></tr>';

	// Credit Sum (Statement / Calculated)
	print '<tr><td>'.$langs->trans("SumCreditStatementCalc").'</td><td class="right nowrap">';
	if ($object->total_credit !== null) {
		$crd_diff = round((float) $object->total_credit - $calc_crd, 2);
		print '<span class="color-success bold">+ '.price($object->total_credit).'</span>';
		print ' <span class="opacitymedium">/ + '.price($calc_crd).'</span> ';
		if (abs($crd_diff) < 0.001) {
			print '<span class="badge badge-status4"><span class="fas fa-check"></span></span>';
		} else {
			print '<span class="badge badge-status8 bold" title="'.dol_escape_htmltag($langs->trans("DeclaredVsCalculatedMismatch", price($crd_diff))).'">'.price($crd_diff).'</span>';
		}
	} else {
		print '<span class="opacitymedium">&mdash; / </span><span class="color-success bold">+ '.price($calc_crd).'</span>';
	}
	print '</td></tr>';

	// Debit Sum (Statement / Calculated)
	print '<tr><td>'.$langs->trans("SumDebitStatementCalc").'</td><td class="right nowrap">';
	if ($object->total_debit !== null) {
		$deb_diff = round((float) $object->total_debit - $calc_deb, 2);
		print '<span class="color-danger bold">- '.price($object->total_debit).'</span>';
		print ' <span class="opacitymedium">/ - '.price($calc_deb).'</span> ';
		if (abs($deb_diff) < 0.001) {
			print '<span class="badge badge-status4"><span class="fas fa-check"></span></span>';
		} else {
			print '<span class="badge badge-status8 bold" title="'.dol_escape_htmltag($langs->trans("DeclaredVsCalculatedMismatch", price($deb_diff))).'">'.price($deb_diff).'</span>';
		}
	} else {
		print '<span class="opacitymedium">&mdash; / </span><span class="color-danger bold">- '.price($calc_deb).'</span>';
	}
	print '</td></tr>';

	// Bank external reference
	print '<tr><td>'.$langs->trans("BankStatementRefExt").'</td><td class="right nowrap">';
	print !empty($object->ref_ext) ? '<b>'.dol_escape_htmltag($object->ref_ext).'</b>' : '<span class="opacitymedium">&mdash;</span>';
	print '</td></tr>';

	// Attached PDF
	print '<tr><td>'.$langs->trans("CertifiedPDF").'</td><td class="right nowrap">';
	if ($pdf_file_name) {
		$relativepath = !empty($object->last_main_doc) ? $object->last_main_doc : $object->fk_bank.'/statement/'.$object->id.'/'.$pdf_file_name;
		$download_url = DOL_URL_ROOT.'/document.php?modulepart=bank&file='.urlencode($relativepath);
		print '<a href="'.$download_url.'" target="_blank" class="badge badge-info" title="'.dol_escape_htmltag($pdf_file_name).'">';
		print '<span class="fas fa-file-pdf paddingright"></span> '.dol_trunc($pdf_file_name, 25);
		print '</a> ';
		$fileinfo = array('name' => $pdf_file_name, 'fullname' => (string) $pdf_file_path);
		$preview_html = $formfile->showPreview($fileinfo, 'bank', $relativepath, 0, 'preview=1');
		if ($preview_html) {
			print $preview_html;
		} else {
			$preview_url = DOL_URL_ROOT.'/document.php?modulepart=bank&attachment=0&file='.urlencode($relativepath);
			print '<a class="pictopreview documentpreview" href="'.$preview_url.'" mime="application/pdf" target="_blank" title="'.$langs->trans("Preview").'">';
			print img_picto($langs->trans("Preview"), 'search-plus', 'class="pictofixedwidth valignmiddle"');
			print '</a>';
		}
	} else {
		print '<span class="opacitymedium">'.$langs->trans("NoPDFFileAttached").'</span> ';
		print '<a href="#bankstatement-documents" class="font-small">('.$langs->trans("AttachPDFBelow").')</a>';
	}
	print '</td></tr>';

	// Latest event (from Agenda ActionComm, falling back to latest header timestamp)
	print '<tr><td>'.$langs->trans("Info").'</td><td class="right font-small opacitymedium">';
	$last_event_html = '';
	if (isModEnabled('agenda')) {
		$sqlLastEvt = "SELECT id, code, label, datep, datec, fk_user_action, fk_user_author";
		$sqlLastEvt .= " FROM ".MAIN_DB_PREFIX."actioncomm";
		$sqlLastEvt .= " WHERE fk_element = ".((int) $object->id);
		$sqlLastEvt .= " AND elementtype IN ('bankrecord', 'bankrecord@ezcompta')";
		$sqlLastEvt .= " AND entity IN (".getEntity('agenda').")";
		$sqlLastEvt .= " ORDER BY datep DESC, id DESC";
		$sqlLastEvt .= $db->plimit(1);
		$resLastEvt = $db->query($sqlLastEvt);
		if ($resLastEvt) {
			$objEvt = $db->fetch_object($resLastEvt);
			$db->free($resLastEvt);
			if ($objEvt) {
				$evtUserId = !empty($objEvt->fk_user_action) ? (int) $objEvt->fk_user_action : (int) $objEvt->fk_user_author;
				$evtUserHtml = '';
				if ($evtUserId > 0) {
					$uevt = new User($db);
					if ($uevt->fetch($evtUserId) > 0) {
						$evtUserHtml = $uevt->getNomUrl(1);
					}
				}
				$evtDate = !empty($objEvt->datep) ? $db->jdate($objEvt->datep) : $db->jdate($objEvt->datec);
				$evtUrl = dol_buildpath('/comm/action/card.php', 1).'?id='.((int) $objEvt->id).'&mainmenu=accountancy';
				$evtLabel = '<a href="'.$evtUrl.'" title="'.dol_escape_htmltag((string) $objEvt->code).'">'.dol_escape_htmltag((string) $objEvt->label).'</a>';
				$last_event_html = $langs->transnoentities("LastEventByOn", $evtLabel, ($evtUserHtml ? $evtUserHtml : '&mdash;'), dol_print_date($evtDate, 'dayhour'));
			}
		}
	}
	if ($last_event_html === '') {
		if (!empty($object->date_lock)) {
			$lock_html = '';
			if (!empty($object->fk_user_lock)) {
				$ulock = new User($db);
				if ($ulock->fetch($object->fk_user_lock) > 0) {
					$lock_html = $ulock->getNomUrl(1);
				}
			}
			$last_event_html = $langs->transnoentities("LockedByOn", ($lock_html ? $lock_html : '&mdash;'), dol_print_date($object->date_lock, 'dayhour'));
		} elseif (!empty($object->date_valid)) {
			$valid_html = '';
			if (!empty($object->fk_user_valid)) {
				$uvalid = new User($db);
				if ($uvalid->fetch($object->fk_user_valid) > 0) {
					$valid_html = $uvalid->getNomUrl(1);
				}
			}
			$last_event_html = $langs->transnoentities("ValidatedByOn", ($valid_html ? $valid_html : '&mdash;'), dol_print_date($object->date_valid, 'dayhour'));
		} else {
			$author_html = '';
			if (!empty($object->fk_user_author)) {
				$uauthor = new User($db);
				if ($uauthor->fetch($object->fk_user_author) > 0) {
					$author_html = $uauthor->getNomUrl(1);
				}
			}
			$last_event_html = $langs->transnoentities("CreatedByOn", ($author_html ? $author_html : '&mdash;'), dol_print_date($object->date_creation, 'dayhour'));
		}
	}
	print $last_event_html;
	print '</td></tr>';

	print '</table>';
	print '</div>';
	print '</div>';
	print '<div class="clearboth"></div>';

	// Notes display
	if (!empty($object->note_public) || !empty($object->note_private)) {
		print '<div class="underbanner clearboth"></div>';
		print '<div class="fichecenter">';
		if (!empty($object->note_public)) {
			print '<div class="fichehalfleft">';
			print '<table class="border centpercent tableforfield">';
			print '<tr><td class="titlefieldfield">'.$langs->trans("NotePublic").'</td><td>'.dol_htmlentitiesbr($object->note_public).'</td></tr>';
			print '</table>';
			print '</div>';
		}
		if (!empty($object->note_private) && $can_edit) {
			print '<div class="fichehalfright">';
			print '<table class="border centpercent tableforfield">';
			print '<tr><td class="titlefieldfield">'.$langs->trans("NotePrivate").'</td><td>'.dol_htmlentitiesbr($object->note_private).'</td></tr>';
			print '</table>';
			print '</div>';
		}
		print '</div>';
		print '<div class="clearboth"></div>';
	}
}

print dol_get_fiche_end();


/*
 * Action buttons
 */

print '<div class="tabsAction">';

if ($can_edit && $object->status == BankRecord::STATUS_DRAFT && $action != 'edit_header') {
	print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=edit_header&token='.newToken().'">'.$langs->trans("Modify").'</a>';
}

if ($can_edit && $object->status == BankRecord::STATUS_DRAFT) {
	print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=auto_link&token='.newToken().'">'.$langs->trans("AutoLinkImportedLines").'</a>';
}

if ($can_validate && $object->status == BankRecord::STATUS_DRAFT) {
	if ($validate_block_msg === '') {
		print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=validate&token='.newToken().'">'.$langs->trans("Validate").'</a>';
	} else {
		print '<a class="butActionRefused classfortooltip" href="#" title="'.dol_escape_htmltag($validate_block_msg).'">'.$langs->trans("Validate").'</a>';
	}
} elseif ($object->status == BankRecord::STATUS_VALIDATED || $object->status == BankRecord::STATUS_RECONCILED) {
	if ($can_validate && $object->status == BankRecord::STATUS_VALIDATED) {
		print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=reopen&token='.newToken().'">'.$langs->trans("ReOpen").'</a>';
	}
	if ($can_lock) {
		$lock_block_msg = $validate_block_msg;
		if ($lock_block_msg === '' && $prev_statement !== null && !$prev_statement->isLocked()) {
			$lock_block_msg = $langs->trans("ErrorPreviousStatementMustBeLocked", $prev_statement->ref);
		} elseif ($lock_block_msg === '' && empty($pdf_file_path)) {
			$lock_block_msg = $langs->trans("ErrorPdfRequiredToLockStatement");
		}
		if ($lock_block_msg === '') {
			print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=lock&token='.newToken().'"><span class="fas fa-lock paddingright"></span>'.$langs->trans("LockStatement").'</a>';
		} else {
			print '<a class="butActionRefused classfortooltip" href="#" title="'.dol_escape_htmltag($lock_block_msg).'"><span class="fas fa-lock paddingright"></span>'.$langs->trans("LockStatement").'</a>';
		}
	}
}

if ($can_delete && !$is_locked) {
	print '<a class="butActionDelete" href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=delete&token='.newToken().'">'.$langs->trans("Delete").'</a>';
}

print '</div>';


/*
 * Statement Lines (Operations)
 */

$warning_title = '';
if ($object->status == BankRecord::STATUS_DRAFT && !$lines_count_matches) {
	$warning_title = ' <span class="color-danger bold font-normal marginleftonly"><span class="fas fa-exclamation-triangle"></span> '.dol_escape_htmltag($warn_msg).'</span>';
}
$export_csv_btn = '';
if ($num_lines > 0) {
	$export_csv_url = $_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=export_csv&token='.newToken();
	$export_csv_btn = '<a class="btnTitle" href="'.$export_csv_url.'" title="'.dol_escape_htmltag($langs->trans("ExportCSV")).'">';
	$export_csv_btn .= '<span class="fas fa-file-csv paddingright"></span>'.$langs->trans("ExportCSV");
	$export_csv_btn .= '</a>';
}
print load_fiche_titre($langs->trans("BankStatementLines").' ('.$num_lines.')'.$warning_title, $export_csv_btn, 'fa-list-ol');

if ($object->status == BankRecord::STATUS_DRAFT && !$lines_count_matches) {
	print '<div class="warning marginbottom"><span class="fas fa-exclamation-triangle paddingright"></span> '.$warn_msg.'</div>';
}
if ($out_of_period_count > 0) {
	print '<div class="error marginbottom"><span class="fas fa-exclamation-triangle paddingright"></span> '.$langs->trans("OutOfPeriodLinesWarning", (string) $out_of_period_count, dol_print_date($object->dt_from, 'day'), dol_print_date($object->dt_to, 'day')).'</div>';
}

$can_add_or_edit = ($can_edit && $object->status == BankRecord::STATUS_DRAFT);
$can_add_lines = ($can_add_or_edit && !empty($allow_manual_lines));
$can_delete_lines = ($can_delete && $object->status == BankRecord::STATUS_DRAFT && (!empty($allow_manual_lines) || $num_lines > (int) $object->nb_operations));
$show_actions_col = ($can_add_or_edit || $can_delete_lines);
$total_cols = $show_actions_col ? 9 : 8;

print '<div class="div-table-responsive-no-min">';

if ($can_add_or_edit && ($can_add_lines || $action == 'editline')) {
	print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	if ($action == 'editline') {
		print '<input type="hidden" name="action" value="updateline">';
		print '<input type="hidden" name="lineid" value="'.$lineid.'">';
	} else {
		print '<input type="hidden" name="action" value="addline">';
	}
}

print '<table class="noborder centpercent">';

// Table Header
print '<tr class="liste_titre">';
print '<th class="liste_titre width50 center">'.$langs->trans("LineId").'</th>';
print '<th class="liste_titre center">'.$langs->trans("Origin").'</th>';
print '<th class="liste_titre width100">'.$langs->trans("Date").'</th>';
print '<th class="liste_titre width100">'.$langs->trans("ValueDate").'</th>';
print '<th class="liste_titre">'.$langs->trans("Label").'</th>';
print '<th class="liste_titre">'.$langs->trans("IsoRef").'</th>';
print '<th class="liste_titre right width100">'.$langs->trans("Debit").'</th>';
print '<th class="liste_titre right width100">'.$langs->trans("Credit").'</th>';
if ($show_actions_col) {
	print '<th class="liste_titre center width100">'.$langs->trans("Action").'</th>';
}
print '</tr>';

// Inline Add Line Row (when drafting, not in editline mode, and manual lines allowed)
if ($can_add_lines && $action != 'editline') {
	$default_bdate = !empty($object->dt_from) ? $object->dt_from : dol_now();
	print '<tr class="oddeven liste_titre_create">';
	print '<td class="center opacitymedium">&mdash;</td>';
	print '<td class="center nowrap"><span class="badge badge-secondary font-small">'.$langs->trans("OriginBankStatement").'</span></td>';
	print '<td class="nowrap">'.$form->selectDate($default_bdate, 'bdate', 0, 0, 0, '', 1, 0).'</td>';
	print '<td class="nowrap">'.$form->selectDate($default_bdate, 'vdate', 0, 0, 0, '', 1, 0).'</td>';
	print '<td><input type="text" name="label" class="centpercent" placeholder="'.$langs->trans("Label").'" required></td>';
	print '<td><input type="text" name="end_to_end_id" class="width125" placeholder="EndToEndId / R&eacute;f"></td>';
	print '<td class="right"><input type="text" name="amount_debit" class="width75 right" placeholder="0.00"></td>';
	print '<td class="right"><input type="text" name="amount_credit" class="width75 right" placeholder="0.00"></td>';
	print '<td class="center nowrap">';
	print '<input type="hidden" name="status" value="0">';
	print '<input type="submit" class="button button-add" value="'.$langs->trans("Add").'">';
	print '</td>';
	print '</tr>';
}

// Display existing lines
if ($num_lines > 0) {
	foreach ($object->lines as $line) {
		/** @var BankRecordLine $line */
		if ($action == 'editline' && $lineid == $line->id && $can_add_or_edit) {
			// Inline Edit Line Form
			print '<tr class="oddeven highlight">';
			print '<td class="center font-small bold">'.$line->id.'</td>';
			print '<td class="center nowrap">'.ezcomptaGetBankLineOriginBadgeHtml($line, $langs).'</td>';
			print '<td class="nowrap">'.$form->selectDate($line->bdate, 'bdate', 0, 0, 0, '', 1, 0).'</td>';
			print '<td class="nowrap">'.$form->selectDate($line->vdate, 'vdate', 0, 0, 0, '', 1, 0).'</td>';
			print '<td><input type="text" name="label" class="centpercent" value="'.dol_escape_htmltag($line->label).'" required></td>';
			print '<td><input type="text" name="end_to_end_id" class="width125" value="'.dol_escape_htmltag((string) $line->end_to_end_id).'"></td>';
			$deb_val = ($line->amount < 0) ? price2num(abs($line->amount)) : '';
			$crd_val = ($line->amount > 0) ? price2num($line->amount) : '';
			print '<td class="right"><input type="text" name="amount_debit" class="width75 right" value="'.$deb_val.'"></td>';
			print '<td class="right"><input type="text" name="amount_credit" class="width75 right" value="'.$crd_val.'"></td>';
			print '<td class="center nowrap">';
			print '<input type="hidden" name="counterparty_name" value="'.dol_escape_htmltag((string) $line->counterparty_name).'">';
			print '<input type="hidden" name="status" value="'.((int) $line->status).'">';
			print '<input type="submit" class="button button-save button-small" value="'.$langs->trans("Save").'"> ';
			print '<a href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'" class="button button-cancel button-small">'.$langs->trans("Cancel").'</a>';
			print '</td>';
			print '</tr>';
		} else {
			// Normal row
			$bdate_ymd = !empty($line->bdate) ? dol_print_date($line->bdate, '%Y-%m-%d') : '';
			$is_out_of_period = ($bdate_ymd !== '' && (($dt_from_ymd !== '' && $bdate_ymd < $dt_from_ymd) || ($dt_to_ymd !== '' && $bdate_ymd > $dt_to_ymd)));
			print '<tr class="oddeven">';
			print '<td class="center font-small opacitymedium">'.$line->id.'</td>';
			print '<td class="center nowrap">'.ezcomptaGetBankLineOriginBadgeHtml($line, $langs).'</td>';
			// Booking date
			print '<td class="nowrap">'.dol_print_date($line->bdate, 'day');
			if ($is_out_of_period) {
				print ' <span class="badge badge-status8 font-small" title="'.dol_escape_htmltag($langs->trans("OutOfPeriodDate")).'"><span class="fas fa-exclamation-triangle"></span></span>';
			}
			print '</td>';
			// Value date
			print '<td class="nowrap opacitymedium">'.dol_print_date($line->vdate, 'day').'</td>';
			// Label & Remittance
			print '<td>';
			print '<b>'.dolPrintText($line->label).'</b>';
			if (!empty($line->note) && $line->note != $line->label) {
				print '<div class="opacitymedium font-small">'.dolPrintText($line->note).'</div>';
			}
			print '</td>';
			// ISO / Bank Ref
			print '<td class="nowrap">';
			if (!empty($line->end_to_end_id)) {
				print '<span class="badge badge-secondary font-small" title="EndToEndId"><span class="fas fa-fingerprint"></span> '.dol_escape_htmltag($line->end_to_end_id).'</span>';
			} elseif (!empty($line->acct_svcr_ref)) {
				print '<span class="badge badge-secondary font-small" title="AcctSvcrRef"><span class="fas fa-fingerprint"></span> '.dol_escape_htmltag($line->acct_svcr_ref).'</span>';
			} elseif (!empty($line->fitid)) {
				print '<span class="badge badge-secondary font-small" title="FITID"><span class="fas fa-fingerprint"></span> '.dol_escape_htmltag($line->fitid).'</span>';
			} elseif (!empty($line->check_number)) {
				print '<span class="badge badge-secondary font-small" title="Ch&egrave;que"><span class="fas fa-money-check"></span> '.dol_escape_htmltag($line->check_number).'</span>';
			} else {
				print '<span class="opacitymedium">&mdash;</span>';
			}
			print '</td>';
			// Debit
			print '<td class="right nowrap">';
			if ($line->amount < 0) {
				print '<span class="color-danger bold">'.price(abs($line->amount)).'</span>';
			}
			print '</td>';
			// Credit
			print '<td class="right nowrap">';
			if ($line->amount > 0) {
				print '<span class="color-success bold">'.price($line->amount).'</span>';
			}
			print '</td>';
			// Actions (only when editable)
			if ($show_actions_col) {
				print '<td class="center nowrap">';
				if ($can_add_or_edit) {
					print '<a href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=editline&lineid='.$line->id.'&token='.newToken().'" class="editfielda paddingright" title="'.$langs->trans("Edit").'">';
					print img_picto($langs->trans("Edit"), 'edit');
					print '</a>';
				}
				if ($can_delete_lines) {
					print '<a href="'.$_SERVER["PHP_SELF"].'?mainmenu=accountancy&id='.$object->id.'&action=ask_deleteline&lineid='.$line->id.'&token='.newToken().'" class="paddingleft" title="'.$langs->trans("Delete").'">';
					print img_picto($langs->trans("Delete"), 'delete');
					print '</a>';
				}
				print '</td>';
			}
			print '</tr>';
		}
	}
} else {
	print '<tr><td colspan="'.$total_cols.'" class="opacitymedium center paddingtop paddingbottom">'.$langs->trans("NoRecordFound").'</td></tr>';
}

// Table Footer (Totals)
$total_debit_calc = isset($stats['calculated_debit']) ? $stats['calculated_debit'] : 0.0;
$total_credit_calc = isset($stats['calculated_credit']) ? $stats['calculated_credit'] : 0.0;
$net_balance_calc = $total_credit_calc - $total_debit_calc;

print '<tr class="liste_total">';
print '<td colspan="6" class="liste_total bold">'.$langs->trans("Total").' ('.$num_lines.' op.) &mdash; ';
print ($net_balance_calc >= 0 ? '<span class="color-success">+ '.price($net_balance_calc).'</span>' : '<span class="color-danger">- '.price(abs($net_balance_calc)).'</span>');
print '</td>';
print '<td class="liste_total right bold color-danger nowrap">- '.price($total_debit_calc).'</td>';
print '<td class="liste_total right bold color-success nowrap">+ '.price($total_credit_calc).'</td>';
if ($show_actions_col) {
	print '<td class="liste_total">&nbsp;</td>';
}
print '</tr>';

print '</table>';

if ($can_add_or_edit && ($can_add_lines || $action == 'editline')) {
	print '</form>';
}

print '</div>';

// Standard Dolibarr Linked Documents + Drag & Drop + Linked Events
$filearray = dol_dir_list($upload_dir, "files", 0, '', '(\.meta|_preview.*\.png)$', $sortfield, (strtolower($sortorder) == 'desc' ? SORT_DESC : SORT_ASC), 1);
$modulepart = 'bank';
$param = '&mainmenu=accountancy&id='.$object->id;
$moreparam = '&mainmenu=accountancy';
$relativepathwithnofile = $object->fk_bank.'/statement/'.$object->id.'/';
print '<div class="fichecenter"><div class="fichehalfleft">';
print '<div id="bankstatement-documents" class="margintoponly">';
include DOL_DOCUMENT_ROOT.'/core/tpl/document_actions_post_headers.tpl.php';
if (!$is_locked && $permissiontoadd) {
	ezcomptaPrintDragAndDropUploadScript();
}
print '</div>';
print '</div><div class="fichehalfright">';
if (isModEnabled('agenda') && ($user->hasRight('agenda', 'myactions', 'read') || $user->hasRight('agenda', 'allactions', 'read'))) {
	$MAXEVENT = 10;
	$morehtmlcenter = dolGetButtonTitle($langs->trans('SeeAll'), '', 'fa fa-bars imgforviewmode', dol_buildpath('/ezcompta/bankstatement_agenda.php', 1).'?mainmenu=accountancy&id='.$object->id);
	$formactions = new FormActions($db);
	$formactions->showactions($object, $object->element.'@'.$object->module, 0, 1, '', $MAXEVENT, 'mainmenu=accountancy', $morehtmlcenter);
}
print '</div></div>';

llxFooter();
$db->close();
