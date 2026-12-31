<?php
/* Copyright (C) 2026 Laurent MAGNIN <laurent.magnin@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 * \file    class/actions_ezcompta.class.php
 * \ingroup ezcompta
 * \brief   Hook actions for EzCompta (BankRecord categories/tags integration).
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

/**
 * Class ActionsEzCompta
 */
class ActionsEzCompta extends CommonHookActions
{
	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Register BankRecord into Dolibarr Categorie type map.
	 *
	 * @param  array<string,mixed> $parameters  Hook metadata
	 * @param  CommonObject        $object      Categorie instance
	 * @param  string              $action      Current action
	 * @param  HookManager         $hookmanager Hook manager
	 * @return int<-1,1>                        0 on success
	 */
	public function constructCategory($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (isModEnabled('ezcompta')) {
			if (is_object($langs)) {
				$langs->load('ezcompta@ezcompta');
			}
			$this->results['bankrecord'] = array(
				'id'        => 436354,
				'code'      => 'bankrecord',
				'cat_fk'    => 'bankrecord',
				'cat_table' => 'bankrecord',
				'obj_class' => 'BankRecord',
				'obj_table' => 'bank_record',
				'label'     => 'BankStatements',
			);
			$this->results['bankimport'] = array(
				'id'        => 436355,
				'code'      => 'bankimport',
				'cat_fk'    => 'bankimport',
				'cat_table' => 'bankimport',
				'obj_class' => 'BankRecordLine',
				'obj_table' => 'bank_import',
				'label'     => 'BankImportMenu',
			);
		}

		return 0;
	}

	/**
	 * Provide element properties for 'bankrecord' so Dolibarr categories/fetchObjectByElement resolve BankRecord.
	 *
	 * @param  array<string,mixed> $parameters  Hook metadata (elementType, elementProperties)
	 * @param  CommonObject|null   $object      Current object
	 * @param  string              $action      Current action
	 * @param  HookManager         $hookmanager Hook manager
	 * @return int<-1,1>                        0 on success
	 */
	public function getElementProperties($parameters, &$object, &$action, $hookmanager)
	{
		global $conf;

		if (isModEnabled('ezcompta') && isset($parameters['elementType']) && in_array($parameters['elementType'], array('bankrecord', 'bankimport'), true)) {
			$elType = (string) $parameters['elementType'];
			$isImport = ($elType === 'bankimport');
			$classFileCheck = $isImport ? 'bankrecordline.class.php' : 'bankrecord.class.php';
			$classpath = file_exists(DOL_DOCUMENT_ROOT.'/custom/ezcompta/class/'.$classFileCheck) ? 'custom/ezcompta/class' : 'ezcompta/class';
			$dirOutput = (!empty($conf->ezcompta) && !empty($conf->ezcompta->dir_output)) ? (string) $conf->ezcompta->dir_output : DOL_DATA_ROOT.'/ezcompta';
			$dirTemp = (!empty($conf->ezcompta) && !empty($conf->ezcompta->dir_temp)) ? (string) $conf->ezcompta->dir_temp : DOL_DATA_ROOT.'/ezcompta/temp';

			$this->results = array(
				'module'        => 'ezcompta',
				'element'       => $elType,
				'table_element' => $isImport ? 'bank_import' : 'bank_record',
				'subelement'    => $elType,
				'classpath'     => $classpath,
				'classfile'     => $isImport ? 'bankrecordline' : 'bankrecord',
				'classname'     => $isImport ? 'BankRecordLine' : 'BankRecord',
				'dir_output'    => $dirOutput,
				'dir_temp'      => $dirTemp,
			);
		}

		return 0;
	}

	/**
	 * Handle add/unlink BankRecord actions inside Dolibarr category card (viewcat.php).
	 *
	 * @param  array<string,mixed> $parameters  Hook metadata (context, type, id)
	 * @param  CommonObject        $object      Categorie object
	 * @param  string              $action      Current action
	 * @param  HookManager         $hookmanager Hook manager
	 * @return int<-1,1>                        0 on success, <0 on error
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!isModEnabled('ezcompta') || strpos((string) $parameters['context'], 'categorycard') === false) {
			return 0;
		}

		$type = isset($parameters['type']) ? (string) $parameters['type'] : '';
		if (!in_array($type, array('bankrecord', 'bankimport'), true) || !($object instanceof Categorie)) {
			return 0;
		}

		$langs->loadLangs(array('ezcompta@ezcompta', 'categories'));
		dol_include_once('/ezcompta/class/bankrecord.class.php');
		dol_include_once('/ezcompta/class/bankrecordline.class.php');

		if ($action === 'addintocategory' && $user->hasRight('ezcompta', 'bankrecord', 'write')) {
			$elemId = GETPOSTINT('elemid');
			if ($elemId > 0) {
				if ($type === 'bankimport') {
					$item = new BankRecordLine($this->db);
					$itemRef = '#'.$elemId;
				} else {
					$item = new BankRecord($this->db);
					$itemRef = '';
				}
				if ($item->fetch($elemId) > 0) {
					$msgRef = ($type === 'bankimport') ? ('#'.$item->id.' - '.$item->label) : (string) $item->ref;
					$res = $object->add_type($item, $type);
					if ($res >= 0) {
						setEventMessages($langs->trans("WasAddedSuccessfully", $msgRef !== '' ? $msgRef : $itemRef), null, 'mesgs');
					} elseif ($object->error === 'DB_ERROR_RECORD_ALREADY_EXISTS') {
						setEventMessages($langs->trans("ObjectAlreadyLinkedToCategory"), null, 'warnings');
					} else {
						setEventMessages($object->error, $object->errors, 'errors');
					}
				}
			}
		} elseif ($action === 'unlink' && $user->hasRight('ezcompta', 'bankrecord', 'write')) {
			$removeElem = GETPOSTINT('removeelem');
			if ($removeElem > 0) {
				$item = ($type === 'bankimport') ? new BankRecordLine($this->db) : new BankRecord($this->db);
				if ($item->fetch($removeElem) > 0) {
					$res = $object->del_type($item, $type);
					if ($res < 0) {
						setEventMessages($object->error, $object->errors, 'errors');
					}
				}
			}
		}

		return 0;
	}

	/**
	 * Render linked BankRecord statements or imported BankRecordLine list and classify form on Dolibarr category view.
	 *
	 * @param  array<string,mixed> $parameters  Hook metadata (context, type, id)
	 * @param  CommonObject        $object      Categorie object
	 * @param  string              $action      Current action
	 * @param  HookManager         $hookmanager Hook manager
	 * @return int<-1,1>                        0 on success
	 */
	public function addMoreCategoriesList($parameters, &$object, &$action, $hookmanager)
	{
		global $form, $langs, $user;

		if (!isModEnabled('ezcompta') || strpos((string) $parameters['context'], 'categorycard') === false) {
			return 0;
		}

		$type = isset($parameters['type']) ? (string) $parameters['type'] : '';
		if (!in_array($type, array('bankrecord', 'bankimport'), true) || !($object instanceof Categorie) || !$user->hasRight('ezcompta', 'bankrecord', 'read')) {
			return 0;
		}

		$langs->loadLangs(array('ezcompta@ezcompta', 'categories', 'banks'));
		dol_include_once('/ezcompta/class/bankrecord.class.php');
		dol_include_once('/ezcompta/class/bankrecordline.class.php');
		dol_include_once('/ezcompta/lib/ezcompta_bankstatement.lib.php');
		if (!is_object($form)) {
			require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
			$form = new Form($this->db);
		}

		if ($type === 'bankimport') {
			return $this->renderBankImportCategoryList($object, $user, $form, $langs);
		}

		$permission = $user->hasRight('ezcompta', 'bankrecord', 'write');
		$out = '';

		if ($permission) {
			$stmtOptions = array();
			$sqlAll = "SELECT rowid, ref, ref_ext, dt_from, dt_to FROM ".MAIN_DB_PREFIX."bank_record";
			$sqlAll .= " WHERE entity IN (".getEntity('bank_record').")";
			$sqlAll .= " ORDER BY dt_to DESC, rowid DESC";
			$resAll = $this->db->query($sqlAll);
			if ($resAll) {
				while ($objR = $this->db->fetch_object($resAll)) {
					$labelOpt = (string) $objR->ref;
					if (!empty($objR->ref_ext)) {
						$labelOpt .= ' - '.$objR->ref_ext;
					}
					if (!empty($objR->dt_from) && !empty($objR->dt_to)) {
						$labelOpt .= ' ('.dol_print_date($this->db->jdate($objR->dt_from), 'day').' - '.dol_print_date($this->db->jdate($objR->dt_to), 'day').')';
					}
					$stmtOptions[(int) $objR->rowid] = $labelOpt;
				}
				$this->db->free($resAll);
			}

			$out .= '<br>';
			$out .= '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'">';
			$out .= '<input type="hidden" name="token" value="'.newToken().'">';
			$out .= '<input type="hidden" name="typeid" value="'.((int) $object->type).'">';
			$out .= '<input type="hidden" name="type" value="bankrecord">';
			$out .= '<input type="hidden" name="id" value="'.((int) $object->id).'">';
			$out .= '<input type="hidden" name="action" value="addintocategory">';
			$out .= '<table class="noborder centpercent">';
			$out .= '<tr class="liste_titre"><td>';
			$out .= $langs->trans("AddBankStatementIntoCategory").' &nbsp;';
			$out .= $form->selectarray('elemid', $stmtOptions, 0, 1, 0, 0, '', 0, 0, 0, '', 'minwidth300');
			$out .= ' <input type="submit" class="button buttongen" value="'.$langs->trans("ClassifyInCategory").'">';
			$out .= '</td></tr>';
			$out .= '</table>';
			$out .= '</form>';
		}

		$stmtIds = $object->getObjectsInCateg('bankrecord', 1);
		$statements = array();
		if (is_array($stmtIds)) {
			foreach ($stmtIds as $stmtId) {
				$tmpStmt = new BankRecord($this->db);
				if ($tmpStmt->fetch((int) $stmtId) > 0) {
					$statements[] = $tmpStmt;
				}
			}
		}

		$out .= '<br>';
		$out .= load_fiche_titre($langs->trans("BankStatements"), '', 'fa-file-invoice-dollar');
		$out .= '<table class="noborder centpercent">';
		$out .= '<tr class="liste_titre">';
		$out .= '<td>'.$langs->trans("Ref").'</td>';
		$out .= '<td>'.$langs->trans("BankStatementRefExt").'</td>';
		$out .= '<td>'.$langs->trans("Period").'</td>';
		$out .= '<td class="right">'.$langs->trans("EndingBalance").'</td>';
		$out .= '<td class="center">'.$langs->trans("Status").'</td>';
		$out .= '<td class="right"></td>';
		$out .= '</tr>';

		if (!empty($statements)) {
			foreach ($statements as $stmtObj) {
				$out .= '<tr class="oddeven">';
				$out .= '<td class="nowrap">'.$stmtObj->getNomUrl(1).'</td>';
				$out .= '<td>'.(!empty($stmtObj->ref_ext) ? dol_escape_htmltag((string) $stmtObj->ref_ext) : '&mdash;').'</td>';
				$out .= '<td class="nowrap">'.dol_print_date($stmtObj->dt_from, 'day').' '.$langs->trans("To").' '.dol_print_date($stmtObj->dt_to, 'day').'</td>';
				$out .= '<td class="right nowrap">'.($stmtObj->closing_balance !== null ? price((float) $stmtObj->closing_balance) : '&mdash;').'</td>';
				$out .= '<td class="center nowrap">'.$stmtObj->getLibStatut(3).'</td>';
				$out .= '<td class="right nowrap">';
				if ($permission) {
					$unlinkUrl = $_SERVER["PHP_SELF"].'?id='.((int) $object->id).'&type=bankrecord&action=unlink&token='.newToken().'&removeelem='.((int) $stmtObj->id);
					$out .= '<a href="'.$unlinkUrl.'">'.$langs->trans("DeleteFromCat").img_picto($langs->trans("DeleteFromCat"), 'unlink', '', 0, 0, 0, '', 'paddingleft').'</a>';
				}
				$out .= '</td>';
				$out .= '</tr>';
			}
		} else {
			$out .= '<tr class="oddeven"><td colspan="6" class="opacitymedium">'.$langs->trans("ThisCategoryHasNoItems").'</td></tr>';
		}
		$out .= '</table>';

		$this->resprints .= $out;

		return 0;
	}

	/**
	 * Render linked BankRecordLine imported rows and classify form on category card.
	 *
	 * @param  Categorie $object Categorie object
	 * @param  User      $user   Current user
	 * @param  Form      $form   Dolibarr form helper
	 * @param  Translate $langs  Translation handler
	 * @return int<0,0>          0
	 */
	protected function renderBankImportCategoryList(Categorie $object, User $user, Form $form, Translate $langs)
	{
		$permission = $user->hasRight('ezcompta', 'bankrecord', 'write');
		$out = '';

		if ($permission) {
			$lineOptions = array();
			$sqlAll = "SELECT rowid, label, bdate, amount_debit, amount_credit FROM ".MAIN_DB_PREFIX."bank_import";
			$sqlAll .= " WHERE deleted_date IS NULL AND ".ezcomptaGetImportedBankLineSqlCondition();
			$sqlAll .= " ORDER BY bdate DESC, rowid DESC";
			$sqlAll .= $this->db->plimit(250, 0);
			$resAll = $this->db->query($sqlAll);
			if ($resAll) {
				while ($objL = $this->db->fetch_object($resAll)) {
					$amt = ((float) $objL->amount_credit > 0) ? '+'.price((float) $objL->amount_credit) : '-'.price((float) $objL->amount_debit);
					$lineOptions[(int) $objL->rowid] = '#'.((int) $objL->rowid).' | '.dol_print_date($this->db->jdate($objL->bdate), 'day').' | '.dol_trunc((string) $objL->label, 50).' ('.$amt.')';
				}
				$this->db->free($resAll);
			}

			$out .= '<br>';
			$out .= '<form method="post" action="'.dol_escape_htmltag($_SERVER["PHP_SELF"]).'">';
			$out .= '<input type="hidden" name="token" value="'.newToken().'">';
			$out .= '<input type="hidden" name="typeid" value="'.((int) $object->type).'">';
			$out .= '<input type="hidden" name="type" value="bankimport">';
			$out .= '<input type="hidden" name="id" value="'.((int) $object->id).'">';
			$out .= '<input type="hidden" name="action" value="addintocategory">';
			$out .= '<table class="noborder centpercent">';
			$out .= '<tr class="liste_titre"><td>';
			$out .= $langs->trans("AddBankImportIntoCategory").' &nbsp;';
			$out .= $form->selectarray('elemid', $lineOptions, 0, 1, 0, 0, '', 0, 0, 0, '', 'minwidth300');
			$out .= ' <input type="submit" class="button buttongen" value="'.$langs->trans("ClassifyInCategory").'">';
			$out .= '</td></tr>';
			$out .= '</table>';
			$out .= '</form>';
		}

		$lineIds = $object->getObjectsInCateg('bankimport', 1);
		$lines = array();
		if (is_array($lineIds)) {
			foreach ($lineIds as $lineId) {
				$tmpLine = new BankRecordLine($this->db);
				if ($tmpLine->fetch((int) $lineId) > 0 && empty($tmpLine->deleted_date)) {
					$lines[] = $tmpLine;
				}
			}
		}

		$out .= '<br>';
		$out .= load_fiche_titre($langs->trans("BankImportListMenu"), '', 'fa-file-import');
		$out .= '<table class="noborder centpercent">';
		$out .= '<tr class="liste_titre">';
		$out .= '<td>'.$langs->trans("LineId").'</td>';
		$out .= '<td>'.$langs->trans("Date").'</td>';
		$out .= '<td>'.$langs->trans("Label").'</td>';
		$out .= '<td class="right">'.$langs->trans("Debit").'</td>';
		$out .= '<td class="right">'.$langs->trans("Credit").'</td>';
		$out .= '<td class="right"></td>';
		$out .= '</tr>';

		if (!empty($lines)) {
			foreach ($lines as $lnObj) {
				$out .= '<tr class="oddeven">';
				$out .= '<td class="nowrap">'.$lnObj->getNomUrl(1).'</td>';
				$out .= '<td class="nowrap">'.dol_print_date($lnObj->bdate, 'day').'</td>';
				$out .= '<td>'.dol_escape_htmltag((string) $lnObj->label).'</td>';
				$out .= '<td class="right nowrap color-danger">'.((float) $lnObj->amount_debit > 0 ? price((float) $lnObj->amount_debit) : '').'</td>';
				$out .= '<td class="right nowrap color-success">'.((float) $lnObj->amount_credit > 0 ? price((float) $lnObj->amount_credit) : '').'</td>';
				$out .= '<td class="right nowrap">';
				if ($permission) {
					$unlinkUrl = $_SERVER["PHP_SELF"].'?id='.((int) $object->id).'&type=bankimport&action=unlink&token='.newToken().'&removeelem='.((int) $lnObj->id);
					$out .= '<a href="'.$unlinkUrl.'">'.$langs->trans("DeleteFromCat").img_picto($langs->trans("DeleteFromCat"), 'unlink', '', 0, 0, 0, '', 'paddingleft').'</a>';
				}
				$out .= '</td>';
				$out .= '</tr>';
			}
		} else {
			$out .= '<tr class="oddeven"><td colspan="6" class="opacitymedium">'.$langs->trans("ThisCategoryHasNoItems").'</td></tr>';
		}
		$out .= '</table>';

		$this->resprints .= $out;

		return 0;
	}
}
