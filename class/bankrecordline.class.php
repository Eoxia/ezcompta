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
 * \file        class/bankrecordline.class.php
 * \ingroup     ezcompta
 * \brief       Class for BankRecordLine (Bank statement line item stored in llx_bank_import)
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobjectline.class.php';

/**
 * Class of bank record detail lines stored in llx_bank_import.
 * Aligned with Dolibarr v25 PR #42993 (ISO 20022 CAMT.053 & SWIFT MT940).
 */
class BankRecordLine extends CommonObjectLine
{
	/**
	 * @var string ID of module.
	 */
	public $module = 'ezcompta';

	/**
	 * @var string ID to identify managed object.
	 */
	public $element = 'bankrecordline';

	/**
	 * @var string Name of table without prefix where object is stored.
	 */
	public $table_element = 'bank_import';

	const STATUS_IMPORTED = 0;
	const STATUS_UNMATCHED = 0;
	const STATUS_RECORDED = 1;
	const STATUS_RECONCILED = 1;
	const STATUS_EXCLUDED = 2;

	/**
	 * @var int Bank import line ID
	 */
	public $rowid;

	/**
	 * @var int|null Imported statement (llx_bank_record) the line comes from
	 */
	public $fk_bank_record_import;

	/**
	 * @var int|null Official statement (llx_bank_record) the line has been reconciled into
	 */
	public $fk_bank_record_statement;

	/**
	 * @var int|null Legacy alias pointing to statement/import record ID
	 */
	public $fk_bank_record;

	/**
	 * @var int Bank account ID in Dolibarr (llx_bank_account.rowid)
	 */
	public $id_account = 0;

	/**
	 * @var string|null OFX Financial Institution Transaction ID
	 */
	public $fitid;

	/**
	 * @var string|null Type of transaction (DIRECTDEBIT, XFER, OTHER...)
	 */
	public $record_type;

	/**
	 * @var string Operation label
	 */
	public $label = '';

	/**
	 * @var string|null Operation code/type origin
	 */
	public $record_type_origin;

	/**
	 * @var string|null Label of operation origin
	 */
	public $label_origin;

	/**
	 * @var string|null Comment / motif
	 */
	public $comment;

	/**
	 * @var string|null Notes / unstructured remittance details
	 */
	public $note;

	/**
	 * @var string|null End to end identification (<EndToEndId>)
	 */
	public $end_to_end_id;

	/**
	 * @var string|null Bank unique transaction reference (<AcctSvcrRef>)
	 */
	public $acct_svcr_ref;

	/**
	 * @var string|null Mandate reference for direct debits (<MndtId>)
	 */
	public $mandate_id;

	/**
	 * @var string|null Check number (<ChqNb>)
	 */
	public $check_number;

	/**
	 * @var string|null Counterparty name (<Dbtr><Nm> or <Cdtr><Nm>)
	 */
	public $counterparty_name;

	/**
	 * @var string|null Counterparty IBAN
	 */
	public $counterparty_iban;

	/**
	 * @var string|null Counterparty BIC
	 */
	public $counterparty_bic;

	/**
	 * @var string|null Structured remittance reference (ISO 11649 / <Strd>)
	 */
	public $remittance_structured;

	/**
	 * @var string|null ISO Bank Transaction Code (e.g. PMNT-ICDT-ESCT)
	 */
	public $bank_tx_code;

	/**
	 * @var string|null National proprietary code (e.g. CFONB)
	 */
	public $proprietary_code;

	/**
	 * @var int|null Booking date timestamp (<BookgDt>)
	 */
	public $bdate;

	/**
	 * @var int|null Value date timestamp (<ValDt>)
	 */
	public $vdate;

	/**
	 * @var int|null Date scraped / discarded
	 */
	public $date_scraped;

	/**
	 * @var float|null Original amount (OFX)
	 */
	public $original_amount;

	/**
	 * @var string|null Original currency (OFX)
	 */
	public $original_currency;

	/**
	 * @var float Debit amount
	 */
	public $amount_debit = 0.0;

	/**
	 * @var float Credit amount
	 */
	public $amount_credit = 0.0;

	/**
	 * @var float Signed amount (+ credit, - debit)
	 */
	public $amount = 0.0;

	/**
	 * @var float|null Running balance printed on the statement line
	 */
	public $balance;

	/**
	 * @var float|null Charges / fees amount (<Chrgs><Amt>)
	 */
	public $charges_amount;

	/**
	 * @var int|null Deleted timestamp
	 */
	public $deleted_date;

	/**
	 * @var int|null Duplicate reference ID
	 */
	public $fk_duplicate_of;

	/**
	 * @var int|null Thirdparty ID in llx_societe
	 */
	public $fk_soc;

	/**
	 * @var int|null Linked main entry in llx_bank
	 */
	public $fk_bank;

	/**
	 * @var int Status (0=Imported/Unmatched, 1=Recorded/Reconciled, 2=Excluded)
	 */
	public $status = 0;

	/**
	 * @var int Creation date timestamp
	 */
	public $datec = 0;

	/**
	 * @var int User author ID
	 */
	public $fk_user_author = 0;

	/**
	 * @var int|null User modifier ID
	 */
	public $fk_user_modif;

	/**
	 * @var string|null Raw source XML / JSON payload
	 */
	public $datas;

	/**
	 * @var string|null Import batch key
	 */
	public $import_key;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
		$this->status = self::STATUS_IMPORTED;
	}

	/**
	 * Hydrate properties from a llx_bank_import database row
	 *
	 * @param  stdClass $obj Row object from DoliDB::fetch_object()
	 * @return void
	 */
	public function hydrateFromObject($obj)
	{
		$this->id = (int) $obj->rowid;
		$this->rowid = (int) $obj->rowid;
		$this->fk_bank_record_import = !empty($obj->fk_bank_record_import) ? (int) $obj->fk_bank_record_import : null;
		$this->fk_bank_record_statement = !empty($obj->fk_bank_record_statement) ? (int) $obj->fk_bank_record_statement : null;
		$this->fk_bank_record = $this->fk_bank_record_statement !== null ? $this->fk_bank_record_statement : $this->fk_bank_record_import;
		$this->id_account = (int) $obj->id_account;
		$this->fitid = isset($obj->fitid) ? $obj->fitid : null;
		$this->record_type = isset($obj->record_type) ? $obj->record_type : null;
		$this->label = (string) $obj->label;
		$this->record_type_origin = isset($obj->record_type_origin) ? $obj->record_type_origin : null;
		$this->label_origin = isset($obj->label_origin) ? $obj->label_origin : null;
		$this->comment = isset($obj->comment) ? $obj->comment : null;
		$this->note = isset($obj->note) ? $obj->note : null;
		$this->end_to_end_id = isset($obj->end_to_end_id) ? $obj->end_to_end_id : null;
		$this->acct_svcr_ref = isset($obj->acct_svcr_ref) ? $obj->acct_svcr_ref : null;
		$this->mandate_id = isset($obj->mandate_id) ? $obj->mandate_id : null;
		$this->check_number = isset($obj->check_number) ? $obj->check_number : null;
		$this->counterparty_name = isset($obj->counterparty_name) ? $obj->counterparty_name : null;
		$this->counterparty_iban = isset($obj->counterparty_iban) ? $obj->counterparty_iban : null;
		$this->counterparty_bic = isset($obj->counterparty_bic) ? $obj->counterparty_bic : null;
		$this->remittance_structured = isset($obj->remittance_structured) ? $obj->remittance_structured : null;
		$this->bank_tx_code = isset($obj->bank_tx_code) ? $obj->bank_tx_code : null;
		$this->proprietary_code = isset($obj->proprietary_code) ? $obj->proprietary_code : null;
		$this->bdate = !empty($obj->bdate) ? $this->db->jdate($obj->bdate) : null;
		$this->vdate = !empty($obj->vdate) ? $this->db->jdate($obj->vdate) : null;
		$this->date_scraped = !empty($obj->date_scraped) ? $this->db->jdate($obj->date_scraped) : null;
		$this->original_amount = isset($obj->original_amount) ? (float) $obj->original_amount : null;
		$this->original_currency = isset($obj->original_currency) ? $obj->original_currency : null;
		$this->amount_debit = (float) $obj->amount_debit;
		$this->amount_credit = (float) $obj->amount_credit;
		$this->amount = abs($this->amount_credit) - abs($this->amount_debit);
		if ($this->amount_credit == 0.0 && $this->amount_debit == 0.0 && $this->original_amount !== null) {
			$this->amount = $this->original_amount;
		}
		$this->balance = isset($obj->balance) ? (float) $obj->balance : null;
		$this->charges_amount = isset($obj->charges_amount) ? (float) $obj->charges_amount : null;
		$this->deleted_date = !empty($obj->deleted_date) ? $this->db->jdate($obj->deleted_date) : null;
		$this->fk_duplicate_of = !empty($obj->fk_duplicate_of) ? (int) $obj->fk_duplicate_of : null;
		$this->fk_soc = !empty($obj->fk_soc) ? (int) $obj->fk_soc : null;
		$this->fk_bank = !empty($obj->fk_bank) ? (int) $obj->fk_bank : null;
		$this->status = (int) $obj->status;
		$this->datec = !empty($obj->datec) ? $this->db->jdate($obj->datec) : 0;
		$this->fk_user_author = (int) $obj->fk_user_author;
		$this->fk_user_modif = !empty($obj->fk_user_modif) ? (int) $obj->fk_user_modif : null;
		$this->datas = isset($obj->datas) ? $obj->datas : null;
		$this->import_key = isset($obj->import_key) ? $obj->import_key : null;
	}

	/**
	 * Compute debit/credit amounts from signed $this->amount when not set explicitly
	 *
	 * @return void
	 */
	protected function syncAmounts()
	{
		if ($this->amount_debit == 0.0 && $this->amount_credit == 0.0 && $this->amount != 0.0) {
			if ($this->amount >= 0) {
				$this->amount_credit = (float) $this->amount;
				$this->amount_debit = 0.0;
			} else {
				$this->amount_credit = 0.0;
				$this->amount_debit = abs((float) $this->amount);
			}
		} else {
			$this->amount_debit = abs((float) $this->amount_debit);
			$this->amount_credit = abs((float) $this->amount_credit);
		}
	}

	/**
	 * Resolve parent bank_account id from fk_bank_record_* if id_account is unset
	 *
	 * @return int Bank account ID or 0 if not found
	 */
	protected function resolveAccountId()
	{
		if ($this->id_account > 0) {
			return (int) $this->id_account;
		}
		$recordId = !empty($this->fk_bank_record_statement) ? (int) $this->fk_bank_record_statement : (!empty($this->fk_bank_record_import) ? (int) $this->fk_bank_record_import : (!empty($this->fk_bank_record) ? (int) $this->fk_bank_record : 0));
		if ($recordId <= 0) {
			return 0;
		}
		$sql = "SELECT fk_bank FROM ".MAIN_DB_PREFIX."bank_record WHERE rowid = ".((int) $recordId);
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj && !empty($obj->fk_bank)) {
				$this->id_account = (int) $obj->fk_bank;
			}
			$this->db->free($resql);
		}
		return (int) $this->id_account;
	}

	/**
	 * Check whether the linked parent statement (current or stored in DB) is locked
	 *
	 * @return bool
	 */
	protected function isParentStatementLocked()
	{
		$stmtIds = array();
		if (!empty($this->fk_bank_record_statement) && (int) $this->fk_bank_record_statement > 0) {
			$stmtIds[(int) $this->fk_bank_record_statement] = (int) $this->fk_bank_record_statement;
		}
		if (!empty($this->id)) {
			$sqlCur = "SELECT fk_bank_record_statement FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".((int) $this->id);
			$resCur = $this->db->query($sqlCur);
			if ($resCur) {
				$objCur = $this->db->fetch_object($resCur);
				$this->db->free($resCur);
				if ($objCur && !empty($objCur->fk_bank_record_statement)) {
					$stmtIds[(int) $objCur->fk_bank_record_statement] = (int) $objCur->fk_bank_record_statement;
				}
			}
		}
		if (empty($stmtIds)) {
			return false;
		}
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."bank_record WHERE rowid IN (".implode(',', array_map('intval', $stmtIds)).") AND status = 3";
		$resql = $this->db->query($sql);
		if ($resql) {
			$locked = ($this->db->num_rows($resql) > 0);
			$this->db->free($resql);
			return $locked;
		}
		return false;
	}

	/**
	 * Create bank import line into database
	 *
	 * @param  User $user      User that creates
	 * @param  int  $notrigger 0=launch triggers after, 1=disable triggers
	 * @return int             Return integer <0 if KO, id of created line if OK
	 */
	public function create(User $user, $notrigger = 0)
	{
		global $langs;

		if ($this->fk_bank_record_statement === null && $this->fk_bank_record_import === null && !empty($this->fk_bank_record)) {
			$this->fk_bank_record_statement = (int) $this->fk_bank_record;
		}

		if ($this->isParentStatementLocked()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$this->resolveAccountId();
		if (empty($this->id_account) || empty($this->bdate)) {
			$this->error = 'ErrorMandatoryParametersNotProvided';
			return -1;
		}

		$this->syncAmounts();
		if (empty($this->datec)) {
			$this->datec = dol_now();
		}
		if (empty($this->fk_user_author)) {
			$this->fk_user_author = (int) $user->id;
		}

		$this->db->begin();

		$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element." (";
		$sql .= "fk_bank_record_import, fk_bank_record_statement, id_account, fitid, record_type, label, ";
		$sql .= "record_type_origin, label_origin, comment, note, ";
		$sql .= "end_to_end_id, acct_svcr_ref, mandate_id, check_number, ";
		$sql .= "counterparty_name, counterparty_iban, counterparty_bic, ";
		$sql .= "remittance_structured, bank_tx_code, proprietary_code, ";
		$sql .= "bdate, vdate, date_scraped, original_amount, original_currency, ";
		$sql .= "amount_debit, amount_credit, balance, charges_amount, ";
		$sql .= "deleted_date, fk_duplicate_of, fk_soc, fk_bank, status, ";
		$sql .= "datec, fk_user_author, import_key, datas";
		$sql .= ") VALUES (";
		$sql .= (!empty($this->fk_bank_record_import) && $this->fk_bank_record_import > 0 ? ((int) $this->fk_bank_record_import) : "NULL").", ";
		$sql .= (!empty($this->fk_bank_record_statement) && $this->fk_bank_record_statement > 0 ? ((int) $this->fk_bank_record_statement) : "NULL").", ";
		$sql .= ((int) $this->id_account).", ";
		$sql .= (!empty($this->fitid) ? "'".$this->db->escape($this->fitid)."'" : "NULL").", ";
		$sql .= (!empty($this->record_type) ? "'".$this->db->escape($this->record_type)."'" : "NULL").", ";
		$sql .= "'".$this->db->escape($this->label)."', ";
		$sql .= (!empty($this->record_type_origin) ? "'".$this->db->escape($this->record_type_origin)."'" : "NULL").", ";
		$sql .= (!empty($this->label_origin) ? "'".$this->db->escape($this->label_origin)."'" : "NULL").", ";
		$sql .= (!empty($this->comment) ? "'".$this->db->escape($this->comment)."'" : "NULL").", ";
		$sql .= (!empty($this->note) ? "'".$this->db->escape($this->note)."'" : "NULL").", ";
		$sql .= (!empty($this->end_to_end_id) ? "'".$this->db->escape($this->end_to_end_id)."'" : "NULL").", ";
		$sql .= (!empty($this->acct_svcr_ref) ? "'".$this->db->escape($this->acct_svcr_ref)."'" : "NULL").", ";
		$sql .= (!empty($this->mandate_id) ? "'".$this->db->escape($this->mandate_id)."'" : "NULL").", ";
		$sql .= (!empty($this->check_number) ? "'".$this->db->escape($this->check_number)."'" : "NULL").", ";
		$sql .= (!empty($this->counterparty_name) ? "'".$this->db->escape($this->counterparty_name)."'" : "NULL").", ";
		$sql .= (!empty($this->counterparty_iban) ? "'".$this->db->escape($this->counterparty_iban)."'" : "NULL").", ";
		$sql .= (!empty($this->counterparty_bic) ? "'".$this->db->escape($this->counterparty_bic)."'" : "NULL").", ";
		$sql .= (!empty($this->remittance_structured) ? "'".$this->db->escape($this->remittance_structured)."'" : "NULL").", ";
		$sql .= (!empty($this->bank_tx_code) ? "'".$this->db->escape($this->bank_tx_code)."'" : "NULL").", ";
		$sql .= (!empty($this->proprietary_code) ? "'".$this->db->escape($this->proprietary_code)."'" : "NULL").", ";
		$sql .= "'".$this->db->idate($this->bdate)."', ";
		$sql .= "'".$this->db->idate(!empty($this->vdate) ? $this->vdate : $this->bdate)."', ";
		$sql .= (!empty($this->date_scraped) ? "'".$this->db->idate($this->date_scraped)."'" : "NULL").", ";
		$sql .= ($this->original_amount !== null ? price2num($this->original_amount) : "NULL").", ";
		$sql .= (!empty($this->original_currency) ? "'".$this->db->escape($this->original_currency)."'" : "NULL").", ";
		$sql .= price2num($this->amount_debit).", ";
		$sql .= price2num($this->amount_credit).", ";
		$sql .= ($this->balance !== null ? price2num($this->balance) : "NULL").", ";
		$sql .= ($this->charges_amount !== null ? price2num($this->charges_amount) : "NULL").", ";
		$sql .= (!empty($this->deleted_date) ? "'".$this->db->idate($this->deleted_date)."'" : "NULL").", ";
		$sql .= (!empty($this->fk_duplicate_of) && $this->fk_duplicate_of > 0 ? ((int) $this->fk_duplicate_of) : "NULL").", ";
		$sql .= (!empty($this->fk_soc) && $this->fk_soc > 0 ? ((int) $this->fk_soc) : "NULL").", ";
		$sql .= (!empty($this->fk_bank) && $this->fk_bank > 0 ? ((int) $this->fk_bank) : "NULL").", ";
		$sql .= ((int) $this->status).", ";
		$sql .= "'".$this->db->idate($this->datec)."', ";
		$sql .= ((int) $this->fk_user_author).", ";
		$sql .= (!empty($this->import_key) ? "'".$this->db->escape($this->import_key)."'" : "NULL").", ";
		$sql .= (!empty($this->datas) ? "'".$this->db->escape($this->datas)."'" : "NULL");
		$sql .= ")";

		dol_syslog(__METHOD__, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			$this->errors[] = $this->error;
			$this->db->rollback();
			return -1;
		}

		$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
		$this->rowid = $this->id;

		$this->db->commit();
		return $this->id;
	}

	/**
	 * Fetch bank import line by ID
	 *
	 * @param  int $id ID of line
	 * @return int    Return integer <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetch($id)
	{
		$sql = "SELECT rowid, fk_bank_record_import, fk_bank_record_statement, id_account, fitid, record_type, label, ";
		$sql .= "record_type_origin, label_origin, comment, note, ";
		$sql .= "end_to_end_id, acct_svcr_ref, mandate_id, check_number, ";
		$sql .= "counterparty_name, counterparty_iban, counterparty_bic, ";
		$sql .= "remittance_structured, bank_tx_code, proprietary_code, ";
		$sql .= "bdate, vdate, date_scraped, original_amount, original_currency, ";
		$sql .= "amount_debit, amount_credit, balance, charges_amount, ";
		$sql .= "deleted_date, fk_duplicate_of, fk_soc, fk_bank, status, ";
		$sql .= "datec, tms, fk_user_author, fk_user_modif, import_key, datas ";
		$sql .= "FROM ".MAIN_DB_PREFIX.$this->table_element." ";
		$sql .= "WHERE rowid = ".((int) $id);

		dol_syslog(__METHOD__, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			if ($this->db->num_rows($resql)) {
				$obj = $this->db->fetch_object($resql);
				if ($obj) {
					$this->hydrateFromObject($obj);
					$this->db->free($resql);
					return 1;
				}
			}
			$this->db->free($resql);
			return 0;
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}
	}

	/**
	 * Update bank import line in database
	 *
	 * @param  User $user      User that updates
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function update(User $user, $notrigger = 0)
	{
		global $langs;

		if ($this->isParentStatementLocked()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$this->fk_user_modif = (int) $user->id;
		$this->syncAmounts();

		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET ";
		$sql .= "fk_bank_record_import = ".(!empty($this->fk_bank_record_import) && $this->fk_bank_record_import > 0 ? ((int) $this->fk_bank_record_import) : "NULL").", ";
		$sql .= "fk_bank_record_statement = ".(!empty($this->fk_bank_record_statement) && $this->fk_bank_record_statement > 0 ? ((int) $this->fk_bank_record_statement) : "NULL").", ";
		$sql .= "record_type = ".(!empty($this->record_type) ? "'".$this->db->escape($this->record_type)."'" : "NULL").", ";
		$sql .= "label = '".$this->db->escape($this->label)."', ";
		$sql .= "comment = ".(!empty($this->comment) ? "'".$this->db->escape($this->comment)."'" : "NULL").", ";
		$sql .= "note = ".(!empty($this->note) ? "'".$this->db->escape($this->note)."'" : "NULL").", ";
		$sql .= "end_to_end_id = ".(!empty($this->end_to_end_id) ? "'".$this->db->escape($this->end_to_end_id)."'" : "NULL").", ";
		$sql .= "acct_svcr_ref = ".(!empty($this->acct_svcr_ref) ? "'".$this->db->escape($this->acct_svcr_ref)."'" : "NULL").", ";
		$sql .= "mandate_id = ".(!empty($this->mandate_id) ? "'".$this->db->escape($this->mandate_id)."'" : "NULL").", ";
		$sql .= "check_number = ".(!empty($this->check_number) ? "'".$this->db->escape($this->check_number)."'" : "NULL").", ";
		$sql .= "counterparty_name = ".(!empty($this->counterparty_name) ? "'".$this->db->escape($this->counterparty_name)."'" : "NULL").", ";
		$sql .= "counterparty_iban = ".(!empty($this->counterparty_iban) ? "'".$this->db->escape($this->counterparty_iban)."'" : "NULL").", ";
		$sql .= "counterparty_bic = ".(!empty($this->counterparty_bic) ? "'".$this->db->escape($this->counterparty_bic)."'" : "NULL").", ";
		$sql .= "remittance_structured = ".(!empty($this->remittance_structured) ? "'".$this->db->escape($this->remittance_structured)."'" : "NULL").", ";
		$sql .= "bank_tx_code = ".(!empty($this->bank_tx_code) ? "'".$this->db->escape($this->bank_tx_code)."'" : "NULL").", ";
		$sql .= "proprietary_code = ".(!empty($this->proprietary_code) ? "'".$this->db->escape($this->proprietary_code)."'" : "NULL").", ";
		$sql .= "bdate = ".(!empty($this->bdate) ? "'".$this->db->idate($this->bdate)."'" : "NULL").", ";
		$sql .= "vdate = ".(!empty($this->vdate) ? "'".$this->db->idate($this->vdate)."'" : "NULL").", ";
		$sql .= "amount_debit = ".price2num($this->amount_debit).", ";
		$sql .= "amount_credit = ".price2num($this->amount_credit).", ";
		$sql .= "balance = ".($this->balance !== null ? price2num($this->balance) : "NULL").", ";
		$sql .= "charges_amount = ".($this->charges_amount !== null ? price2num($this->charges_amount) : "NULL").", ";
		$sql .= "fk_soc = ".(!empty($this->fk_soc) && $this->fk_soc > 0 ? ((int) $this->fk_soc) : "NULL").", ";
		$sql .= "fk_bank = ".(!empty($this->fk_bank) && $this->fk_bank > 0 ? ((int) $this->fk_bank) : "NULL").", ";
		$sql .= "status = ".((int) $this->status).", ";
		$sql .= "fk_user_modif = ".((int) $this->fk_user_modif)." ";
		$sql .= "WHERE rowid = ".((int) $this->id);

		dol_syslog(__METHOD__, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			return 1;
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}
	}

	/**
	 * Delete bank import line
	 *
	 * @param  User $user      User that deletes
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function delete(User $user, $notrigger = 0)
	{
		global $langs;

		if ($this->isParentStatementLocked()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$sqlCat = "DELETE FROM ".MAIN_DB_PREFIX."categorie_bankimport WHERE fk_bankimport = ".((int) $this->id);
		$this->db->query($sqlCat);

		$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".((int) $this->id);
		$resql = $this->db->query($sql);
		if ($resql) {
			return 1;
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}
	}

	/**
	 * Sets object to given categories.
	 *
	 * @param  int[]|int $categories Array of category IDs or single category ID
	 * @return int                   Return integer <0 if KO, >0 if OK
	 */
	public function setCategories($categories)
	{
		return $this->setCategoriesCommon($categories, 'bankimport');
	}

	/**
	 * Return clickable HTML link (with optional tooltip) for this imported bank line.
	 *
	 * @param  int    $withpicto 0=No picto, 1=Include picto into link, 2=Only picto
	 * @param  string $option    Optional link mode
	 * @param  int    $notooltip 1=Disable tooltip
	 * @param  string $morecss   Additional CSS classes
	 * @return string            HTML link
	 */
	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $morecss = '')
	{
		global $langs;

		$url = dol_buildpath('/ezcompta/bankstatement_import.php', 1).'?mainmenu=accountancy&mode=list&search_rowid='.((int) $this->id);
		$refLabel = '#'.((int) $this->id);
		if (!empty($this->fitid)) {
			$refLabel .= ' ('.$this->fitid.')';
		}

		$tooltip = '<u>'.$langs->trans("BankImportLine").'</u>';
		$tooltip .= '<br><b>'.$langs->trans("LineId").':</b> #'.((int) $this->id);
		if (!empty($this->label)) {
			$tooltip .= '<br><b>'.$langs->trans("Label").':</b> '.dol_escape_htmltag((string) $this->label);
		}
		if (!empty($this->bdate)) {
			$tooltip .= '<br><b>'.$langs->trans("Date").':</b> '.dol_print_date($this->bdate, 'day');
		}

		$linkstart = '<a href="'.$url.'"';
		if (empty($notooltip)) {
			$linkstart .= ' title="'.dolPrintHTMLForAttribute($tooltip).'" class="classfortooltip'.($morecss ? ' '.$morecss : '').'"';
		} elseif ($morecss) {
			$linkstart .= ' class="'.dol_escape_htmltag($morecss).'"';
		}
		$linkstart .= '>';
		$linkend = '</a>';

		$result = $linkstart;
		if ($withpicto) {
			$result .= img_object(($notooltip ? '' : $tooltip), 'bank_account', 'class="paddingright"');
		}
		if ($withpicto != 2) {
			$result .= dol_escape_htmltag($refLabel);
		}
		$result .= $linkend;

		return $result;
	}

	/**
	 * Return the status label or badge
	 *
	 * @param  int $mode 0=long label, 1=short label, 2=picto, 3=badge
	 * @return string    Label or HTML badge
	 */
	public function getLibStatut($mode = 3)
	{
		global $langs;

		if ($this->status == self::STATUS_RECORDED) {
			return '<span class="badge badge-status4 badge-status">'.$langs->trans("BankLineReconciled").'</span>';
		} elseif ($this->status == self::STATUS_EXCLUDED) {
			return '<span class="badge badge-status5 badge-status">'.$langs->trans("Excluded").'</span>';
		} else {
			return '<span class="badge badge-status0 badge-status">'.$langs->trans("BankLineNotReconciled").'</span>';
		}
	}
}
