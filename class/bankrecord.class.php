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
 * \file        class/bankrecord.class.php
 * \ingroup     ezcompta
 * \brief       CRUD class file for BankRecord (Official bank statement)
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once __DIR__.'/bankrecordline.class.php';

/**
 * Class for BankRecord (Bank statement header)
 * Follows ISO 20022 CAMT.053 & SWIFT MT940 banking standards.
 * Only the official bank statement values (opening_balance, closing_balance, total_debit, total_credit)
 * are stored natively in the table. Calculated balances from transactions are computed on the fly.
 */
class BankRecord extends CommonObject
{
	/**
	 * @var string ID of module.
	 */
	public $module = 'ezcompta';

	/**
	 * @var string ID to identify managed object.
	 */
	public $element = 'bankrecord';

	/**
	 * @var string Name of table without prefix where object is stored.
	 */
	public $table_element = 'bank_record';

	/**
	 * @var string Name of table without prefix where lines are stored.
	 */
	public $table_element_line = 'bank_import';

	/**
	 * @var string Class name of line object.
	 */
	public $class_element_line = 'BankRecordLine';

	/**
	 * @var string Foreign key in lines table pointing to parent object.
	 */
	public $fk_element = 'fk_bank_record_statement';

	/**
	 * @var string String with name of icon for bankrecord.
	 */
	public $picto = 'fa-file-invoice-dollar';

	/**
	 * @var int<0, 1>|string|null 1 = entity is managed
	 */
	public $ismultientitymanaged = 1;

	/**
	 * @var int<0, 1> 1 when object is initialized as specimen
	 */
	public $specimen = 0;

	/**
	 * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,notnull?:int<-1,1>,visible:int<-6,6>|string}> Minimal field descriptors required by Dolibarr ActionComm/show_actions_done
	 */
	public $fields = array(
		'rowid'   => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'position' => 1, 'notnull' => 1, 'visible' => 0),
		'ref'     => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'position' => 10, 'notnull' => 1, 'visible' => 1),
		'fk_bank' => array('type' => 'integer', 'label' => 'BankAccount', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1),
		'status'  => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'position' => 100, 'notnull' => 1, 'visible' => 1),
	);

	const STATUS_DRAFT = 0;
	const STATUS_VALIDATED = 1;
	const STATUS_RECONCILED = 2;
	const STATUS_LOCKED = 3;
	const STATUS_CANCELED = 9;

	/**
	 * @var int Bank record ID
	 */
	public $rowid;

	/**
	 * @var string Reference / Legal sequence number (e.g. 2026-10 or 010)
	 */
	public $ref;

	/**
	 * @var int Multi-company entity ID
	 */
	public $entity = 1;

	/**
	 * @var string|null External system reference / Open Banking ID
	 */
	public $ref_ext;

	/**
	 * @var int Foreign key to bank account (llx_bank_account.rowid)
	 */
	public $fk_bank;

	/**
	 * @var int Start date timestamp
	 */
	public $dt_from;

	/**
	 * @var int End date timestamp
	 */
	public $dt_to;

	/**
	 * @var float|null Opening balance read on official bank PDF statement (ISO 20022: OPBD / MT940: :60F:)
	 */
	public $opening_balance;

	/**
	 * @var float|null Closing balance read on official bank PDF statement (ISO 20022: CLBD / MT940: :62F:)
	 */
	public $closing_balance;

	/**
	 * @var float|null Total debit read on official bank PDF statement (ISO 20022: TtlDbtNtries)
	 */
	public $total_debit;

	/**
	 * @var float|null Total credit read on official bank PDF statement (ISO 20022: TtlCdtNtries)
	 */
	public $total_credit;

	/**
	 * @var int|null Total number of operations/entries on the official bank statement (ISO 20022: NbOfNtries)
	 */
	public $nb_operations;

	/**
	 * @var int Status (0=Draft/In progress, 1=Validated, 2=Reconciled, 3=Locked, 9=Canceled)
	 */
	public $status;

	/**
	 * @var int User author ID
	 */
	public $fk_user_author;

	/**
	 * @var int|null User last modifier ID
	 */
	public $fk_user_modif;

	/**
	 * @var int|null User validator ID
	 */
	public $fk_user_valid;

	/**
	 * @var int|null User locker ID
	 */
	public $fk_user_lock;

	/**
	 * @var string|null Legacy note field
	 */
	public $note;

	/**
	 * @var string|null Private accounting notes
	 */
	public $note_private;

	/**
	 * @var string|null Public notes (for PDF / exports)
	 */
	public $note_public;

	/**
	 * @var string|null Document generation template model
	 */
	public $model_pdf;

	/**
	 * @var string Relative path to last generated main document / uploaded PDF
	 */
	public $last_main_doc;

	/**
	 * @var string|null Mass import batch key
	 */
	public $import_key;

	/**
	 * @var int Creation date
	 */
	public $date_creation;

	/**
	 * @var int|null Validation date
	 */
	public $date_valid;

	/**
	 * @var int|null Lock date
	 */
	public $date_lock;

	/**
	 * @var array<BankRecordLine> Lines of statement
	 */
	public $lines = array();

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		global $conf;

		$this->db = $db;
		$this->status = self::STATUS_DRAFT;
		$this->entity = (!empty($conf->entity) ? (int) $conf->entity : 1);
	}

	/**
	 * Initialize specimen object for numbering preview
	 *
	 * @return int 1
	 */
	public function initAsSpecimen()
	{
		$this->id = 0;
		$this->ref = 'SPECIMEN';
		$this->specimen = 1;
		$this->entity = 1;
		$this->fk_bank = 1;
		$this->dt_from = dol_now() - 30 * 86400;
		$this->dt_to = dol_now();
		$this->date_creation = dol_now();
		$this->datec = dol_now();
		$this->opening_balance = 1000.0;
		$this->closing_balance = 1500.0;
		$this->total_debit = 500.0;
		$this->total_credit = 1000.0;
		$this->nb_operations = 5;
		$this->status = self::STATUS_DRAFT;
		return 1;
	}

	/**
	 * Return next reference for bank record
	 *
	 * @return string|int Next reference string, or -1 on error
	 */
	public function getNextNumRef()
	{
		global $langs;
		$langs->load("ezcompta@ezcompta");

		$addon = getDolGlobalString('EZCOMPTA_BANKSTATEMENT_ADDON', 'mod_bankstatement_bankomatik');
		if ($addon == 'mod_bankstatement_standard') {
			$addon = 'mod_bankstatement_bankomatik';
		} elseif ($addon == 'mod_bankstatement_free') {
			$addon = 'mod_bankstatement_bankanarchie';
		} elseif ($addon == 'mod_bankstatement_advanced') {
			$addon = 'mod_bankstatement_bankalchimiste';
		}

		$file = $addon.'.php';
		$classname = $addon;

		$res = dol_include_once('/ezcompta/core/modules/ezcompta/'.$file);
		if ($res <= 0) {
			$res = dol_include_once('/core/modules/ezcompta/'.$file);
		}

		if (class_exists($classname)) {
			$obj = new $classname($this->db);
			$numref = $obj->getNextValue($this);
			if ($numref !== -1 && $numref !== false) {
				return $numref;
			} else {
				$this->error = $obj->error;
				return -1;
			}
		} else {
			$this->error = "Numbering module '".$addon."' not found";
			return -1;
		}
	}

	/**
	 * Create bank record into database
	 *
	 * @param  User $user      User that creates
	 * @param  int  $notrigger 0=launch triggers after, 1=disable triggers
	 * @return int             Return integer <0 if KO, id of created object if OK
	 */
	public function create(User $user, $notrigger = 0)
	{
		global $conf;

		$error = 0;

		$now = dol_now();
		$this->date_creation = $now;
		$this->fk_user_author = $user->id;
		if (empty($this->entity)) {
			$this->entity = (!empty($conf->entity) ? (int) $conf->entity : 1);
		}

		if (empty($this->ref)) {
			$addon = getDolGlobalString('EZCOMPTA_BANKSTATEMENT_ADDON', 'mod_bankstatement_bankomatik');
			if ($addon != 'mod_bankstatement_bankanarchie' && $addon != 'mod_bankstatement_free') {
				$numref = $this->getNextNumRef();
				if ($numref !== -1 && !empty($numref)) {
					$this->ref = (string) $numref;
				}
			}
		}

		if (!empty($this->note) && empty($this->note_private)) {
			$this->note_private = $this->note;
		}

		$this->db->begin();

		$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element." (";
		$sql .= "ref, entity, ref_ext, fk_bank, dt_from, dt_to, opening_balance, closing_balance, total_debit, total_credit, nb_operations, status, fk_user_author, note_private, note_public, model_pdf, last_main_doc, import_key, date_creation";
		$sql .= ") VALUES (";
		$sql .= "'".$this->db->escape($this->ref)."', ";
		$sql .= ((int) $this->entity).", ";
		$sql .= (!empty($this->ref_ext) ? "'".$this->db->escape($this->ref_ext)."'" : "NULL").", ";
		$sql .= ((int) $this->fk_bank).", ";
		$sql .= "'".$this->db->idate($this->dt_from)."', ";
		$sql .= "'".$this->db->idate($this->dt_to)."', ";
		$sql .= ($this->opening_balance !== null && $this->opening_balance !== '' ? price2num($this->opening_balance) : "NULL").", ";
		$sql .= ($this->closing_balance !== null && $this->closing_balance !== '' ? price2num($this->closing_balance) : "NULL").", ";
		$sql .= ($this->total_debit !== null && $this->total_debit !== '' ? price2num($this->total_debit) : "NULL").", ";
		$sql .= ($this->total_credit !== null && $this->total_credit !== '' ? price2num($this->total_credit) : "NULL").", ";
		$sql .= ($this->nb_operations !== null && $this->nb_operations !== '' ? ((int) $this->nb_operations) : "NULL").", ";
		$sql .= ((int) $this->status).", ";
		$sql .= ((int) $this->fk_user_author).", ";
		$sql .= (!empty($this->note_private) ? "'".$this->db->escape($this->note_private)."'" : "NULL").", ";
		$sql .= (!empty($this->note_public) ? "'".$this->db->escape($this->note_public)."'" : "NULL").", ";
		$sql .= (!empty($this->model_pdf) ? "'".$this->db->escape($this->model_pdf)."'" : "NULL").", ";
		$sql .= (!empty($this->last_main_doc) ? "'".$this->db->escape($this->last_main_doc)."'" : "NULL").", ";
		$sql .= (!empty($this->import_key) ? "'".$this->db->escape($this->import_key)."'" : "NULL").", ";
		$sql .= "'".$this->db->idate($this->date_creation)."'";
		$sql .= ")";

		dol_syslog(__METHOD__, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			$this->errors[] = $this->error;
			$error++;
		}

		if (!$error) {
			$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
			$this->rowid = $this->id;

			if (!$notrigger) {
				$this->prepareActionMessage('EZCOMPTA_BANKRECORD_CREATE');
				$result = $this->call_trigger('EZCOMPTA_BANKRECORD_CREATE', $user);
				if ($result < 0) {
					$error++;
				}
			}
		}

		if (!$error) {
			$this->db->commit();
			return $this->id;
		} else {
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Fetch bank record by ID or Ref
	 *
	 * @param  int    $id  ID of record
	 * @param  string $ref Ref of record
	 * @return int         Return integer <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetch($id, $ref = null)
	{
		$sql = "SELECT rowid, ref, entity, ref_ext, fk_bank, dt_from, dt_to, opening_balance, closing_balance, total_debit, total_credit, nb_operations, status, fk_user_author, fk_user_modif, fk_user_valid, fk_user_lock, note_private, note_public, model_pdf, last_main_doc, import_key, date_creation, date_valid, date_lock, tms";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
		if ($id > 0) {
			$sql .= " WHERE rowid = ".((int) $id);
		} elseif (!empty($ref)) {
			$sql .= " WHERE ref = '".$this->db->escape($ref)."'";
		} else {
			return -1;
		}

		dol_syslog(__METHOD__, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			if ($this->db->num_rows($resql)) {
				$obj = $this->db->fetch_object($resql);
				if ($obj) {
					$this->id = (int) $obj->rowid;
					$this->rowid = (int) $obj->rowid;
					$this->ref = $obj->ref;
					$this->entity = isset($obj->entity) ? (int) $obj->entity : 1;
					$this->ref_ext = isset($obj->ref_ext) ? $obj->ref_ext : null;
					$this->fk_bank = (int) $obj->fk_bank;
					$this->dt_from = $this->db->jdate($obj->dt_from);
					$this->dt_to = $this->db->jdate($obj->dt_to);
					$this->opening_balance = $obj->opening_balance !== null ? (float) $obj->opening_balance : null;
					$this->closing_balance = $obj->closing_balance !== null ? (float) $obj->closing_balance : null;
					$this->total_debit = $obj->total_debit !== null ? (float) $obj->total_debit : null;
					$this->total_credit = $obj->total_credit !== null ? (float) $obj->total_credit : null;
					$this->nb_operations = $obj->nb_operations !== null ? (int) $obj->nb_operations : null;
					$this->status = (int) $obj->status;
					$this->fk_user_author = (int) $obj->fk_user_author;
					$this->fk_user_modif = !empty($obj->fk_user_modif) ? (int) $obj->fk_user_modif : null;
					$this->fk_user_valid = !empty($obj->fk_user_valid) ? (int) $obj->fk_user_valid : null;
					$this->fk_user_lock = !empty($obj->fk_user_lock) ? (int) $obj->fk_user_lock : null;
					$this->note_private = isset($obj->note_private) ? $obj->note_private : null;
					$this->note_public = isset($obj->note_public) ? $obj->note_public : null;
					$this->note = $this->note_private;
					$this->model_pdf = isset($obj->model_pdf) ? $obj->model_pdf : null;
					$this->last_main_doc = isset($obj->last_main_doc) ? $obj->last_main_doc : null;
					$this->import_key = isset($obj->import_key) ? $obj->import_key : null;
					$this->date_creation = $this->db->jdate($obj->date_creation);
					$this->date_valid = !empty($obj->date_valid) ? $this->db->jdate($obj->date_valid) : null;
					$this->date_lock = !empty($obj->date_lock) ? $this->db->jdate($obj->date_lock) : null;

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
	 * Update bank record in database
	 *
	 * @param  User $user      User that updates
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function update(User $user, $notrigger = 0)
	{
		global $langs;

		if ($this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$this->fk_user_modif = $user->id;

		if (!empty($this->note) && empty($this->note_private)) {
			$this->note_private = $this->note;
		}

		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET ";
		$sql .= "ref = '".$this->db->escape($this->ref)."', ";
		$sql .= "ref_ext = ".(!empty($this->ref_ext) ? "'".$this->db->escape($this->ref_ext)."'" : "NULL").", ";
		$sql .= "fk_bank = ".((int) $this->fk_bank).", ";
		$sql .= "dt_from = '".$this->db->idate($this->dt_from)."', ";
		$sql .= "dt_to = '".$this->db->idate($this->dt_to)."', ";
		$sql .= "opening_balance = ".($this->opening_balance !== null && $this->opening_balance !== '' ? price2num($this->opening_balance) : "NULL").", ";
		$sql .= "closing_balance = ".($this->closing_balance !== null && $this->closing_balance !== '' ? price2num($this->closing_balance) : "NULL").", ";
		$sql .= "total_debit = ".($this->total_debit !== null && $this->total_debit !== '' ? price2num($this->total_debit) : "NULL").", ";
		$sql .= "total_credit = ".($this->total_credit !== null && $this->total_credit !== '' ? price2num($this->total_credit) : "NULL").", ";
		$sql .= "nb_operations = ".($this->nb_operations !== null && $this->nb_operations !== '' ? ((int) $this->nb_operations) : "NULL").", ";
		$sql .= "status = ".((int) $this->status).", ";
		$sql .= "fk_user_modif = ".((int) $this->fk_user_modif).", ";
		$sql .= "date_valid = ".(!empty($this->date_valid) ? "'".$this->db->idate($this->date_valid)."'" : "NULL").", ";
		$sql .= "fk_user_valid = ".(!empty($this->fk_user_valid) ? ((int) $this->fk_user_valid) : "NULL").", ";
		$sql .= "date_lock = ".(!empty($this->date_lock) ? "'".$this->db->idate($this->date_lock)."'" : "NULL").", ";
		$sql .= "fk_user_lock = ".(!empty($this->fk_user_lock) ? ((int) $this->fk_user_lock) : "NULL").", ";
		$sql .= "note_private = ".(!empty($this->note_private) ? "'".$this->db->escape($this->note_private)."'" : "NULL").", ";
		$sql .= "note_public = ".(!empty($this->note_public) ? "'".$this->db->escape($this->note_public)."'" : "NULL").", ";
		$sql .= "model_pdf = ".(!empty($this->model_pdf) ? "'".$this->db->escape($this->model_pdf)."'" : "NULL").", ";
		$sql .= "last_main_doc = ".(!empty($this->last_main_doc) ? "'".$this->db->escape($this->last_main_doc)."'" : "NULL").", ";
		$sql .= "import_key = ".(!empty($this->import_key) ? "'".$this->db->escape($this->import_key)."'" : "NULL")." ";
		$sql .= "WHERE rowid = ".((int) $this->id);

		dol_syslog(__METHOD__, LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			if (!$notrigger) {
				$this->prepareActionMessage('EZCOMPTA_BANKRECORD_MODIFY');
				$result = $this->call_trigger('EZCOMPTA_BANKRECORD_MODIFY', $user);
				if ($result < 0) {
					return -1;
				}
			}
			return 1;
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}
	}

	/**
	 * Delete bank record and detach or remove its exclusive lines in llx_bank_import
	 *
	 * @param  User $user      User that deletes
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function delete(User $user, $notrigger = 0)
	{
		global $langs;

		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLockedCannotDelete");
			return -1;
		}

		$this->db->begin();

		$id = (int) $this->id;
		$error = 0;

		if (!$notrigger) {
			$this->prepareActionMessage('EZCOMPTA_BANKRECORD_DELETE');
			$result = $this->call_trigger('EZCOMPTA_BANKRECORD_DELETE', $user);
			if ($result < 0) {
				$error++;
			}
		}

		if (!$error) {
			// Remove lines entered exclusively for this official statement (no imported source)
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."bank_import WHERE fk_bank_record_statement = ".$id." AND fk_bank_record_import IS NULL";
			$this->db->query($sql);

			// Remove un-reconciled lines imported exclusively for this import record
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."bank_import WHERE fk_bank_record_import = ".$id." AND fk_bank_record_statement IS NULL";
			$this->db->query($sql);

			// Detach lines that still belong to another record
			$sql = "UPDATE ".MAIN_DB_PREFIX."bank_import SET fk_bank_record_statement = NULL WHERE fk_bank_record_statement = ".$id;
			$this->db->query($sql);

			$sql = "UPDATE ".MAIN_DB_PREFIX."bank_import SET fk_bank_record_import = NULL WHERE fk_bank_record_import = ".$id;
			$this->db->query($sql);

			// Unlink categories / tags
			$sql = "DELETE FROM ".MAIN_DB_PREFIX."categorie_bankrecord WHERE fk_bankrecord = ".$id;
			$this->db->query($sql);

			$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".$id;
			$resql = $this->db->query($sql);
			if (!$resql) {
				$this->error = $this->db->lasterror();
				$error++;
			}
		}

		if (!$error) {
			$this->db->commit();
			return 1;
		} else {
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Link an imported line from llx_bank_import to this statement
	 *
	 * @param  int $import_id ID of llx_bank_import row
	 * @return int            Return integer <0 if KO, >0 if OK
	 */
	public function link_line($import_id)
	{
		global $langs;

		if (empty($this->id) || empty($import_id)) {
			return -1;
		}
		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$sql = "UPDATE ".MAIN_DB_PREFIX."bank_import ";
		$sql .= "SET fk_bank_record_statement = ".((int) $this->id)." ";
		$sql .= "WHERE rowid = ".((int) $import_id);

		$resql = $this->db->query($sql);
		return $resql ? 1 : -1;
	}

	/**
	 * Automatically link imported lines falling within this statement period
	 *
	 * @return int Number of newly linked lines, or -1 on error
	 */
	public function auto_link_lines()
	{
		global $langs;

		if (empty($this->id) || empty($this->fk_bank) || empty($this->dt_from) || empty($this->dt_to)) {
			return -1;
		}
		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$date_start = dol_print_date($this->dt_from, '%Y-%m-%d');
		$date_end = dol_print_date($this->dt_to, '%Y-%m-%d');

		$sql = "UPDATE ".MAIN_DB_PREFIX."bank_import ";
		$sql .= "SET fk_bank_record_statement = ".((int) $this->id)." ";
		$sql .= "WHERE id_account = ".((int) $this->fk_bank)." ";
		$sql .= "AND bdate >= '".$this->db->escape($date_start)."' ";
		$sql .= "AND bdate <= '".$this->db->escape($date_end)."' ";
		$sql .= "AND deleted_date IS NULL ";
		$sql .= "AND (import_key IS NOT NULL OR fitid IS NOT NULL OR datas IS NOT NULL OR fk_bank_record_import IS NOT NULL OR date_scraped IS NOT NULL OR record_type_origin IS NOT NULL) ";
		$sql .= "AND fk_bank_record_statement IS NULL";

		$resql = $this->db->query($sql);
		if ($resql) {
			return $this->db->affected_rows($resql);
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}
	}

	/**
	 * Fetch lines linked to this statement from llx_bank_import
	 *
	 * @return array<BankRecordLine> Array of lines
	 */
	public function fetch_lines()
	{
		$this->lines = array();

		if (empty($this->id)) {
			return $this->lines;
		}

		$id = (int) $this->id;
		$sql = "SELECT rowid, fk_bank_record_import, fk_bank_record_statement, id_account, fitid, record_type, label, ";
		$sql .= "record_type_origin, label_origin, comment, note, ";
		$sql .= "end_to_end_id, acct_svcr_ref, mandate_id, check_number, ";
		$sql .= "counterparty_name, counterparty_iban, counterparty_bic, ";
		$sql .= "remittance_structured, bank_tx_code, proprietary_code, ";
		$sql .= "bdate, vdate, date_scraped, original_amount, original_currency, ";
		$sql .= "amount_debit, amount_credit, balance, charges_amount, ";
		$sql .= "deleted_date, fk_duplicate_of, fk_soc, fk_bank, status, ";
		$sql .= "datec, tms, fk_user_author, fk_user_modif, import_key, datas ";
		$sql .= "FROM ".MAIN_DB_PREFIX."bank_import ";
		$sql .= "WHERE (fk_bank_record_statement = ".$id." OR fk_bank_record_import = ".$id.") ";
		$sql .= "AND deleted_date IS NULL ";
		$sql .= "ORDER BY bdate ASC, rowid ASC";

		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$line = new BankRecordLine($this->db);
				$line->hydrateFromObject($obj);
				$this->lines[] = $line;
			}
			$this->db->free($resql);
		}

		return $this->lines;
	}

	/**
	 * Sets object to given categories.
	 *
	 * @param  int[]|int $categories Array of category IDs or single category ID
	 * @return int                   Return integer <0 if KO, >0 if OK
	 */
	public function setCategories($categories)
	{
		return $this->setCategoriesCommon($categories, 'bankrecord');
	}

	/**
	 * Alias of fetch_lines()
	 *
	 * @return array<BankRecordLine> Array of lines
	 */
	public function fetchLines()
	{
		return $this->fetch_lines();
	}

	/**
	 * Alias of fetch_lines()
	 *
	 * @return array<BankRecordLine> Array of lines
	 */
	public function fetchAllLines()
	{
		return $this->fetch_lines();
	}

	/**
	 * Calculate dynamic stats on-the-fly from statement transactions in llx_bank_import.
	 *
	 * @return array<string, float|int> Array with calculated_debit, calculated_credit, nb_operations, calculated_end_balance, gap
	 */
	public function getCalculatedStats()
	{
		$stats = array(
			'nb_operations' => 0,
			'nb_reconciled' => 0,
			'remaining_amount' => 0.0,
			'calculated_debit' => 0.0,
			'calculated_credit' => 0.0,
			'calculated_end_balance' => 0.0,
			'gap' => 0.0,
		);

		if (empty($this->id)) {
			return $stats;
		}

		$id = (int) $this->id;
		$sql = "SELECT COUNT(rowid) as nb, SUM(ABS(amount_debit)) as debit, SUM(ABS(amount_credit)) as credit, ";
		$sql .= "SUM(CASE WHEN status = 1 OR (fk_bank IS NOT NULL AND fk_bank > 0) THEN 1 ELSE 0 END) as nb_reconciled, ";
		$sql .= "SUM(CASE WHEN status != 1 AND (fk_bank IS NULL OR fk_bank <= 0) THEN (ABS(amount_debit) + ABS(amount_credit)) ELSE 0 END) as remaining_amount ";
		$sql .= "FROM ".MAIN_DB_PREFIX."bank_import ";
		$sql .= "WHERE (fk_bank_record_statement = ".$id." OR fk_bank_record_import = ".$id.") ";
		$sql .= "AND deleted_date IS NULL";

		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj) {
				$stats['nb_operations'] = (int) $obj->nb;
				$stats['nb_reconciled'] = (int) $obj->nb_reconciled;
				$stats['remaining_amount'] = (float) $obj->remaining_amount;
				$stats['calculated_debit'] = (float) $obj->debit;
				$stats['calculated_credit'] = (float) $obj->credit;
				$stats['total_debit'] = (float) $obj->debit;
				$stats['total_credit'] = (float) $obj->credit;

				if ($this->opening_balance !== null) {
					$stats['calculated_end_balance'] = (float) ($this->opening_balance + $stats['calculated_credit'] - $stats['calculated_debit']);
					if ($this->closing_balance !== null) {
						$stats['gap'] = (float) round($this->closing_balance - $stats['calculated_end_balance'], 2);
					}
				}
			}
			$this->db->free($resql);
		}

		return $stats;
	}

	/**
	 * Fetch an adjacent statement ('prev' or 'next') on the same bank account
	 *
	 * @param  string $direction 'prev' or 'next'
	 * @return BankRecord|null   Adjacent BankRecord or null if none
	 */
	protected function fetchAdjacentStatement($direction)
	{
		if (empty($this->fk_bank)) {
			return null;
		}
		$ref_date = ($direction === 'prev') ? $this->dt_from : $this->dt_to;
		if (empty($ref_date)) {
			return null;
		}

		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$this->table_element." ";
		$sql .= "WHERE fk_bank = ".((int) $this->fk_bank)." ";
		if (!empty($this->id)) {
			$sql .= "AND rowid != ".((int) $this->id)." ";
		}
		if ($direction === 'prev') {
			$sql .= "AND dt_to < '".dol_print_date($ref_date, '%Y-%m-%d')."' ";
			$sql .= "ORDER BY dt_to DESC, rowid DESC LIMIT 1";
		} else {
			$sql .= "AND dt_from > '".dol_print_date($ref_date, '%Y-%m-%d')."' ";
			$sql .= "ORDER BY dt_from ASC, rowid ASC LIMIT 1";
		}

		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			$this->db->free($resql);
			if ($obj && !empty($obj->rowid)) {
				$adj = new BankRecord($this->db);
				if ($adj->fetch((int) $obj->rowid) > 0) {
					return $adj;
				}
			}
		}

		return null;
	}

	/**
	 * Fetch the immediate previous statement on the same bank account
	 *
	 * @return BankRecord|null Previous BankRecord or null if none
	 */
	public function fetchPreviousStatement()
	{
		return $this->fetchAdjacentStatement('prev');
	}

	/**
	 * Fetch the immediate next statement on the same bank account
	 *
	 * @return BankRecord|null Next BankRecord or null if none
	 */
	public function fetchNextStatement()
	{
		return $this->fetchAdjacentStatement('next');
	}

	/**
	 * Check whether the statement is in permanent locked status
	 *
	 * @return bool
	 */
	public function isLocked()
	{
		return ((int) $this->status === self::STATUS_LOCKED);
	}

	/**
	 * Check stored DB status to prevent in-memory status bypass on locked records
	 *
	 * @return bool
	 */
	protected function isLockedInDb()
	{
		if (empty($this->id)) {
			return false;
		}
		$sql = "SELECT status FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".((int) $this->id);
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			$this->db->free($resql);
			if ($obj && (int) $obj->status === self::STATUS_LOCKED) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check if at least one certified PDF file is attached to this statement
	 *
	 * @return bool
	 */
	public function hasAttachedPdf()
	{
		global $conf;

		if (empty($this->id) || empty($this->fk_bank) || empty($conf->bank->dir_output)) {
			return false;
		}
		if (!empty($this->last_main_doc)) {
			$candidate = $conf->bank->dir_output.'/'.$this->last_main_doc;
			if (dol_is_file($candidate) && dol_strtolower((string) pathinfo($candidate, PATHINFO_EXTENSION)) === 'pdf') {
				return true;
			}
		}
		$dir_statement = $conf->bank->dir_output.'/'.$this->fk_bank.'/statement/'.$this->id;
		if (dol_is_dir($dir_statement)) {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
			$files = dol_dir_list($dir_statement, 'files', 0, '\.[pP][dD][fF]$');
			if (!empty($files)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Verify statement line count, zero balance gap, and continuity with adjacent statements
	 *
	 * @return int Return integer <0 if KO (sets $this->error), >0 if OK
	 */
	public function checkValidationCoherence()
	{
		global $langs;

		$langs->load("ezcompta@ezcompta");
		$this->fetch_lines();
		$nb_lines = count($this->lines);

		if ($this->nb_operations !== null && $this->nb_operations > 0 && $nb_lines != $this->nb_operations) {
			$this->error = $langs->trans("ErrorLinesCountMismatchWithNbOperations", $nb_lines, $this->nb_operations);
			return -1;
		}

		if ($this->opening_balance === null || $this->closing_balance === null) {
			$this->error = $langs->trans("ErrorBalancesRequiredToValidate");
			return -1;
		}

		$stats = $this->getCalculatedStats();
		$gap = isset($stats['gap']) ? (float) $stats['gap'] : 0.0;
		if (abs($gap) >= 0.001) {
			$this->error = $langs->trans("ErrorBalanceGapMustBeZero", price($gap));
			return -1;
		}

		$prev = $this->fetchPreviousStatement();
		if ($prev !== null && $prev->closing_balance !== null && $this->opening_balance !== null) {
			if (abs((float) $this->opening_balance - (float) $prev->closing_balance) >= 0.001) {
				$this->error = $langs->trans("ErrorOpeningBalanceMismatchPrev", price($this->opening_balance), price($prev->closing_balance), $prev->ref);
				return -1;
			}
		}

		$next = $this->fetchNextStatement();
		if ($next !== null && $next->opening_balance !== null && $this->closing_balance !== null) {
			if (abs((float) $this->closing_balance - (float) $next->opening_balance) >= 0.001) {
				$this->error = $langs->trans("ErrorClosingBalanceMismatchNext", price($this->closing_balance), price($next->opening_balance), $next->ref);
				return -1;
			}
		}

		return 1;
	}

	/**
	 * Sync $this->last_main_doc with PDF files stored in $upload_dir
	 *
	 * @param  string $upload_dir Directory path for statement documents
	 * @param  User   $user       User performing the update
	 * @return void
	 */
	public function syncLastMainDoc($upload_dir, User $user)
	{
		if (empty($this->id) || empty($upload_dir)) {
			return;
		}
		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			return;
		}
		$pdf_files = is_dir($upload_dir) ? glob($upload_dir.'/*.pdf') : array();
		$new_main_doc = !empty($pdf_files) ? $this->fk_bank.'/statement/'.$this->id.'/'.basename((string) end($pdf_files)) : null;
		if ($this->last_main_doc !== $new_main_doc) {
			$this->last_main_doc = $new_main_doc;
			$this->update($user);
		}
	}

	/**
	 * Return status badge
	 *
	 * @param  int    $mode 0=long label, 1=short label, 2=picto, 3=badge
	 * @return string       Status HTML
	 */
	public function getLibStatut($mode = 3)
	{
		global $langs;

		if ($this->status == self::STATUS_LOCKED) {
			return '<span class="badge badge-status6 badge-status"><span class="fas fa-lock paddingright"></span>'.$langs->trans("Locked").'</span>';
		} elseif ($this->status == self::STATUS_RECONCILED) {
			return '<span class="badge badge-status6 badge-status">'.$langs->trans("Reconciled").'</span>';
		} elseif ($this->status == self::STATUS_VALIDATED) {
			return '<span class="badge badge-status4 badge-status">'.$langs->trans("Validated").'</span>';
		} elseif ($this->status == self::STATUS_CANCELED) {
			return '<span class="badge badge-status5 badge-status">'.$langs->trans("Canceled").'</span>';
		} else {
			return '<span class="badge badge-status1 badge-status">'.$langs->trans("Draft").'</span>';
		}
	}

	/**
	 * Validate bank record
	 *
	 * @param  User $user      User that validates
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function validate(User $user, $notrigger = 0)
	{
		global $langs;

		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		if ($this->checkValidationCoherence() < 0) {
			return -1;
		}

		$this->status = self::STATUS_VALIDATED;
		$this->date_valid = dol_now();
		$this->fk_user_valid = $user->id;
		$res = $this->update($user, 1);
		if ($res > 0 && !$notrigger) {
			$this->prepareActionMessage('EZCOMPTA_BANKRECORD_VALIDATE');
			$trigres = $this->call_trigger('EZCOMPTA_BANKRECORD_VALIDATE', $user);
			if ($trigres < 0) {
				return -1;
			}
		}
		return $res;
	}

	/**
	 * Permanently lock bank record (sanctuarized, cannot be reopened, edited or deleted)
	 *
	 * @param  User $user      User that locks
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function lock(User $user, $notrigger = 0)
	{
		global $langs;

		$langs->load("ezcompta@ezcompta");

		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$this->error = $langs->trans("ErrorBankStatementAlreadyLocked");
			return -1;
		}

		if (!in_array((int) $this->status, array(self::STATUS_VALIDATED, self::STATUS_RECONCILED), true)) {
			$this->error = $langs->trans("ErrorBankStatementMustBeValidatedToLock");
			return -1;
		}

		if ($this->checkValidationCoherence() < 0) {
			return -1;
		}

		// Require M-1 statement on the same bank account to be locked (except for the very first statement)
		$prev = $this->fetchPreviousStatement();
		if ($prev !== null && (int) $prev->status !== self::STATUS_LOCKED) {
			$this->error = $langs->trans("ErrorPreviousStatementMustBeLocked", $prev->ref);
			return -1;
		}

		if (!$this->hasAttachedPdf()) {
			$this->error = $langs->trans("ErrorPdfRequiredToLockStatement");
			return -1;
		}

		$this->status = self::STATUS_LOCKED;
		$this->date_lock = dol_now();
		$this->fk_user_lock = (int) $user->id;
		$res = $this->update($user, 1);
		if ($res > 0 && !$notrigger) {
			$this->prepareActionMessage('EZCOMPTA_BANKRECORD_LOCK');
			$trigres = $this->call_trigger('EZCOMPTA_BANKRECORD_LOCK', $user);
			if ($trigres < 0) {
				return -1;
			}
		}
		return $res;
	}

	/**
	 * Re-open bank record to draft status
	 *
	 * @param  User $user      User that re-opens
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function reopen(User $user, $notrigger = 0)
	{
		global $langs;

		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLockedCannotReopen");
			return -1;
		}

		$this->status = self::STATUS_DRAFT;
		$this->date_valid = null;
		$this->fk_user_valid = null;
		$res = $this->update($user, 1);
		if ($res > 0 && !$notrigger) {
			$this->prepareActionMessage('EZCOMPTA_BANKRECORD_REOPEN');
			$trigres = $this->call_trigger('EZCOMPTA_BANKRECORD_REOPEN', $user);
			if ($trigres < 0) {
				return -1;
			}
		}
		return $res;
	}

	/**
	 * Load the info information in the object
	 *
	 * @param  int  $id ID of object
	 * @return void
	 */
	public function info($id)
	{
		$sql = "SELECT rowid, date_creation as datec, tms as datem, date_valid as datev, date_lock as datel, fk_user_author, fk_user_modif, fk_user_valid, fk_user_lock";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE rowid = ".((int) $id);

		$result = $this->db->query($sql);
		if ($result) {
			if ($this->db->num_rows($result)) {
				$obj = $this->db->fetch_object($result);
				if ($obj) {
					$this->id = (int) $obj->rowid;
					$this->user_creation_id = !empty($obj->fk_user_author) ? (int) $obj->fk_user_author : null;
					$this->user_modification_id = !empty($obj->fk_user_modif) ? (int) $obj->fk_user_modif : null;
					$this->user_validation_id = !empty($obj->fk_user_valid) ? (int) $obj->fk_user_valid : null;
					$this->fk_user_lock = !empty($obj->fk_user_lock) ? (int) $obj->fk_user_lock : null;
					$this->date_creation = $this->db->jdate($obj->datec);
					$this->date_modification = empty($obj->datem) ? '' : $this->db->jdate($obj->datem);
					$this->date_validation = empty($obj->datev) ? '' : $this->db->jdate($obj->datev);
					$this->date_lock = empty($obj->datel) ? null : $this->db->jdate($obj->datel);
				}
			}
			$this->db->free($result);
		} else {
			dol_print_error($this->db);
		}
	}

	/**
	 * Return link to bank record with picto
	 *
	 * @param  int    $withpicto             0=No picto, 1=Include picto, 2=Picto only
	 * @param  string $option                Options
	 * @param  int    $notooltip             0=Tooltip, 1=No tooltip
	 * @param  int    $save_lastsearch_value Save search
	 * @param  string $morecss               More css
	 * @return string                        HTML link
	 */
	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $save_lastsearch_value = -1, $morecss = '')
	{
		global $langs;

		$result = '';
		$url = dol_buildpath('/ezcompta/bankstatement_card.php', 1).'?mainmenu=accountancy&id='.$this->id;

		$label = '<u>'.$langs->trans("BankStatement").'</u>';
		$label .= '<br><b>'.$langs->trans("Ref").':</b> '.$this->ref;
		if (!empty($this->dt_from) && !empty($this->dt_to)) {
			$label .= '<br><b>'.$langs->trans("Period").':</b> '.dol_print_date($this->dt_from, 'day').' - '.dol_print_date($this->dt_to, 'day');
		}
		if ($this->closing_balance !== null) {
			$label .= '<br><b>'.$langs->trans("EndingBalance").':</b> '.price($this->closing_balance);
		}

		$linkclose = '';
		if (empty($notooltip)) {
			$linkclose .= ' title="'.dol_escape_htmltag($label, 1).'" class="classfortooltip'.($morecss ? ' '.$morecss : '').'"';
		} else {
			$linkclose .= ($morecss ? ' class="'.$morecss.'"' : '');
		}

		$linkstart = '<a href="'.$url.'"'.$linkclose.'>';
		$linkend = '</a>';

		$picto = 'fa-file-invoice-dollar';

		if ($withpicto) {
			$result .= ($linkstart.img_picto('', $picto, 'class="paddingright"').$linkend);
		}
		if ($withpicto != 2) {
			$result .= $linkstart.$this->ref.$linkend;
		}

		return $result;
	}

	/**
	 * Add a statement line into llx_bank_import
	 *
	 * @param  int         $bdate                   Booking date
	 * @param  int         $vdate                   Value date
	 * @param  float       $amount                  Signed amount (+ credit, - debit)
	 * @param  string      $label                   Operation label
	 * @param  string      $currency_code           Currency code
	 * @param  float       $charges_amount          Charges amount
	 * @param  string|null $end_to_end_id           End to end ID
	 * @param  string|null $acct_svcr_ref           Account servicer reference
	 * @param  string|null $mandate_id              Mandate reference
	 * @param  string|null $check_number            Check number
	 * @param  string|null $counterparty_name       Counterparty name
	 * @param  string|null $counterparty_iban       Counterparty IBAN
	 * @param  string|null $counterparty_bic        Counterparty BIC
	 * @param  string|null $note                    Unstructured remittance / notes
	 * @param  string|null $remittance_structured   Structured remittance
	 * @param  string|null $bank_tx_code            Bank transaction code
	 * @param  string|null $proprietary_code        Proprietary code
	 * @param  int|null    $fk_soc                  Thirdparty ID
	 * @param  int|null    $fk_bank                 Linked llx_bank entry ID
	 * @param  int         $status                  Status
	 * @param  string|null $datas                   Datas
	 * @param  string|null $import_key              Import key
	 * @param  int         $notrigger               0=launch triggers, 1=disable
	 * @return int                                  >0 if OK, <0 if KO
	 */
	public function addline(
		$bdate,
		$vdate,
		$amount,
		$label,
		$currency_code = 'EUR',
		$charges_amount = 0.0,
		$end_to_end_id = null,
		$acct_svcr_ref = null,
		$mandate_id = null,
		$check_number = null,
		$counterparty_name = null,
		$counterparty_iban = null,
		$counterparty_bic = null,
		$note = null,
		$remittance_structured = null,
		$bank_tx_code = null,
		$proprietary_code = null,
		$fk_soc = null,
		$fk_bank = null,
		$status = 0,
		$datas = null,
		$import_key = null,
		$notrigger = 0
	) {
		global $user, $langs;

		if (empty($this->id)) {
			return -1;
		}
		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$line = new BankRecordLine($this->db);
		$line->fk_bank_record_statement = (int) $this->id;
		$line->fk_bank_record = (int) $this->id;
		$line->id_account = (int) $this->fk_bank;
		$line->bdate = $bdate;
		$line->vdate = !empty($vdate) ? $vdate : $bdate;
		$line->amount = (float) $amount;
		$line->label = $label;
		$line->original_currency = !empty($currency_code) ? $currency_code : null;
		$line->charges_amount = (float) $charges_amount;
		$line->end_to_end_id = $end_to_end_id;
		$line->acct_svcr_ref = $acct_svcr_ref;
		$line->mandate_id = $mandate_id;
		$line->check_number = $check_number;
		$line->counterparty_name = $counterparty_name;
		$line->counterparty_iban = $counterparty_iban;
		$line->counterparty_bic = $counterparty_bic;
		$line->note = $note;
		$line->remittance_structured = $remittance_structured;
		$line->bank_tx_code = $bank_tx_code;
		$line->proprietary_code = $proprietary_code;
		$line->fk_soc = $fk_soc;
		$line->fk_bank = $fk_bank;
		$line->status = (int) $status;
		$line->datas = $datas;
		$line->import_key = $import_key;

		$res = $line->create($user);
		if ($res > 0) {
			$this->fetch_lines();
			if (!$notrigger) {
				$this->prepareActionMessage('EZCOMPTA_BANKRECORD_ADDLINE', $line);
				$trigres = $this->call_trigger('EZCOMPTA_BANKRECORD_ADDLINE', $user);
				if ($trigres < 0) {
					return -1;
				}
			}
			return $res;
		} else {
			$this->error = $line->error;
			$this->errors = $line->errors;
			return -1;
		}
	}

	/**
	 * Update a statement line in llx_bank_import
	 *
	 * @param  int         $rowid                   Line ID
	 * @param  int         $bdate                   Booking date
	 * @param  int         $vdate                   Value date
	 * @param  float       $amount                  Signed amount (+ credit, - debit)
	 * @param  string      $label                   Operation label
	 * @param  string      $currency_code           Currency code
	 * @param  float       $charges_amount          Charges amount
	 * @param  string|null $end_to_end_id           End to end ID
	 * @param  string|null $acct_svcr_ref           Account servicer reference
	 * @param  string|null $mandate_id              Mandate reference
	 * @param  string|null $check_number            Check number
	 * @param  string|null $counterparty_name       Counterparty name
	 * @param  string|null $counterparty_iban       Counterparty IBAN
	 * @param  string|null $counterparty_bic        Counterparty BIC
	 * @param  string|null $note                    Unstructured remittance / notes
	 * @param  string|null $remittance_structured   Structured remittance
	 * @param  string|null $bank_tx_code            Bank transaction code
	 * @param  string|null $proprietary_code        Proprietary code
	 * @param  int|null    $fk_soc                  Thirdparty ID
	 * @param  int|null    $fk_bank                 Linked llx_bank entry
	 * @param  int         $status                  Status
	 * @param  int         $notrigger               0=launch triggers, 1=disable
	 * @return int                                  >0 if OK, <0 if KO
	 */
	public function updateline(
		$rowid,
		$bdate,
		$vdate,
		$amount,
		$label,
		$currency_code = 'EUR',
		$charges_amount = 0.0,
		$end_to_end_id = null,
		$acct_svcr_ref = null,
		$mandate_id = null,
		$check_number = null,
		$counterparty_name = null,
		$counterparty_iban = null,
		$counterparty_bic = null,
		$note = null,
		$remittance_structured = null,
		$bank_tx_code = null,
		$proprietary_code = null,
		$fk_soc = null,
		$fk_bank = null,
		$status = 0,
		$notrigger = 0
	) {
		global $user, $langs;

		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$line = new BankRecordLine($this->db);
		if ($line->fetch($rowid) <= 0) {
			return -1;
		}

		$lineBefore = clone $line;

		$line->bdate = $bdate;
		$line->vdate = !empty($vdate) ? $vdate : $bdate;
		$line->amount = (float) $amount;
		$line->amount_debit = 0.0;
		$line->amount_credit = 0.0;
		$line->label = $label;
		$line->original_currency = !empty($currency_code) ? $currency_code : $line->original_currency;
		$line->charges_amount = (float) $charges_amount;
		$line->end_to_end_id = $end_to_end_id;
		$line->acct_svcr_ref = $acct_svcr_ref;
		$line->mandate_id = $mandate_id;
		$line->check_number = $check_number;
		$line->counterparty_name = $counterparty_name;
		$line->counterparty_iban = $counterparty_iban;
		$line->counterparty_bic = $counterparty_bic;
		$line->note = $note;
		$line->remittance_structured = $remittance_structured;
		$line->bank_tx_code = $bank_tx_code;
		$line->proprietary_code = $proprietary_code;
		$line->fk_soc = $fk_soc;
		$line->fk_bank = $fk_bank;
		$line->status = (int) $status;

		$res = $line->update($user);
		if ($res > 0) {
			$this->fetch_lines();
			if (!$notrigger) {
				$this->prepareActionMessage('EZCOMPTA_BANKRECORD_MODIFYLINE', $line, '', $lineBefore);
				$trigres = $this->call_trigger('EZCOMPTA_BANKRECORD_MODIFYLINE', $user);
				if ($trigres < 0) {
					return -1;
				}
			}
			return $res;
		} else {
			$this->error = $line->error;
			$this->errors = $line->errors;
			return -1;
		}
	}

	/**
	 * Delete or unlink a statement line from llx_bank_import
	 *
	 * @param  User $user      User that deletes
	 * @param  int  $line_id   ID of line to delete/unlink
	 * @param  int  $notrigger 0=launch triggers, 1=disable
	 * @return int             >0 if OK, <0 if KO
	 */
	public function deleteline(User $user, $line_id, $notrigger = 0)
	{
		global $langs;

		if ((int) $this->status === self::STATUS_LOCKED || $this->isLockedInDb()) {
			$langs->load("ezcompta@ezcompta");
			$this->error = $langs->trans("ErrorBankStatementLocked");
			return -1;
		}

		$line = new BankRecordLine($this->db);
		if ($line->fetch($line_id) > 0) {
			if ($line->fk_bank_record_statement == $this->id || $line->fk_bank_record_import == $this->id) {
				$was_detached = (!empty($line->fk_bank_record_import) && $line->fk_bank_record_statement == $this->id);
				$line_snapshot = clone $line;
				if ($was_detached) {
					// Imported line: only detach from this official statement
					$line->fk_bank_record_statement = null;
					$res = $line->update($user);
				} else {
					$res = $line->delete($user);
				}
				if ($res > 0) {
					$this->fetch_lines();
					if (!$notrigger) {
						$extra = $was_detached ? 'Action: Détachée du relevé officiel (import conservé)' : 'Action: Supprimée';
						$this->prepareActionMessage('EZCOMPTA_BANKRECORD_DELETELINE', $line_snapshot, $extra);
						$trigres = $this->call_trigger('EZCOMPTA_BANKRECORD_DELETELINE', $user);
						if ($trigres < 0) {
							return -1;
						}
					}
					return 1;
				}
				$this->error = $line->error;
				$this->errors = $line->errors;
			}
		}
		return -1;
	}

	/**
	 * Populate actiontypecode, actionmsg2 (short label) and actionmsg (detailed content)
	 * before invoking call_trigger() so ActionComm entries always contain complete statement/line details.
	 *
	 * @param  string              $action     Trigger code
	 * @param  BankRecordLine|null $line       Optional line object for ADDLINE / MODIFYLINE / DELETELINE
	 * @param  string              $extra      Optional extra note line
	 * @param  BankRecordLine|null $lineBefore Optional pre-update line snapshot for Before / After diff
	 * @return void
	 */
	public function prepareActionMessage($action, $line = null, $extra = '', $lineBefore = null)
	{
		global $langs;

		$langs->loadLangs(array('agenda', 'banks', 'bills', 'companies', 'compta', 'ezcompta@ezcompta', 'other'));

		$labelKeys = array(
			'EZCOMPTA_BANKRECORD_CREATE'     => 'BankRecordCreatedInDolibarr',
			'EZCOMPTA_BANKRECORD_MODIFY'     => 'BankRecordModifiedInDolibarr',
			'EZCOMPTA_BANKRECORD_VALIDATE'   => 'BankRecordValidatedInDolibarr',
			'EZCOMPTA_BANKRECORD_LOCK'       => 'BankRecordLockedInDolibarr',
			'EZCOMPTA_BANKRECORD_REOPEN'     => 'BankRecordReopenedInDolibarr',
			'EZCOMPTA_BANKRECORD_DELETE'     => 'BankRecordDeletedInDolibarr',
			'EZCOMPTA_BANKRECORD_ADDLINE'    => 'BankRecordAddLineInDolibarr',
			'EZCOMPTA_BANKRECORD_MODIFYLINE' => 'BankRecordModifyLineInDolibarr',
			'EZCOMPTA_BANKRECORD_DELETELINE' => 'BankRecordDeleteLineInDolibarr',
			'EZCOMPTA_BANKRECORD_AUTOLINK'   => 'BankRecordAutoLinkInDolibarr',
		);

		$ref = !empty($this->newref) ? $this->newref : $this->ref;
		$labelKey = isset($labelKeys[$action]) ? $labelKeys[$action] : $action;
		$title = $langs->transnoentities($labelKey, $ref);

		$lines = array($title);
		$lines[] = $langs->transnoentities('Ref').': '.$ref.(!empty($this->ref_ext) ? ' ('.$langs->transnoentities('BankStatementRefExt').': '.$this->ref_ext.')' : '');
		if (!empty($this->fk_bank)) {
			$lines[] = $langs->transnoentities('BankAccount').': #'.((int) $this->fk_bank);
		}
		if (!empty($this->dt_from) && !empty($this->dt_to)) {
			$lines[] = $langs->transnoentities('Period').': '.dol_print_date($this->dt_from, 'day').' - '.dol_print_date($this->dt_to, 'day');
		}

		if ($line !== null) {
			$lines[] = $langs->transnoentities('LineId').': #'.((int) $line->id);
			if ($lineBefore !== null) {
				$diffLines = $this->formatLineChangesForAction($lineBefore, $line, $langs);
				if (!empty($diffLines)) {
					$lines[] = $langs->transnoentities('LineChangesBeforeAfter');
					foreach ($diffLines as $diffLine) {
						$lines[] = $diffLine;
					}
				} else {
					$lines[] = $langs->transnoentities('NoLineFieldModified');
				}
			} else {
				if (!empty($line->bdate)) {
					$lines[] = $langs->transnoentities('Date').': '.dol_print_date($line->bdate, 'day')
						.(!empty($line->vdate) ? ' ('.$langs->transnoentities('ValueDate').': '.dol_print_date($line->vdate, 'day').')' : '');
				}
				$lines[] = $langs->transnoentities('Label').': '.(string) $line->label;
				$isoRef = !empty($line->end_to_end_id) ? $line->end_to_end_id : (!empty($line->acct_svcr_ref) ? $line->acct_svcr_ref : (!empty($line->fitid) ? $line->fitid : (!empty($line->check_number) ? $line->check_number : '')));
				if ($isoRef !== '') {
					$lines[] = $langs->transnoentities('IsoRef').': '.$isoRef;
				}
				$amt = (float) $line->amount;
				$lines[] = ($amt < 0 ? $langs->transnoentities('Debit').': -'.price(abs($amt)) : $langs->transnoentities('Credit').': +'.price($amt));
			}
		} else {
			if ($this->opening_balance !== null) {
				$lines[] = $langs->transnoentities('InitialBalance').': '.price($this->opening_balance);
			}
			if ($this->closing_balance !== null) {
				$lines[] = $langs->transnoentities('EndingBalance').': '.price($this->closing_balance);
			}
			if ($this->total_debit !== null || $this->total_credit !== null) {
				$lines[] = $langs->transnoentities('TotalDebit').': '.($this->total_debit !== null ? price($this->total_debit) : '-')
					.' | '.$langs->transnoentities('TotalCredit').': '.($this->total_credit !== null ? price($this->total_credit) : '-');
			}
			if ($this->nb_operations !== null) {
				$lines[] = $langs->transnoentities('NbOfOperations').': '.((int) $this->nb_operations);
			}
			$lines[] = $langs->transnoentities('Status').': '.trim(strip_tags(html_entity_decode((string) $this->getLibStatut(0), ENT_QUOTES, 'UTF-8')));
		}

		if ($extra !== '') {
			$lines[] = $extra;
		}

		$this->actiontypecode = 'AC_OTH_AUTO';
		$this->actionmsg2 = $title;
		$this->actionmsg = implode("\n", $lines);
	}

	/**
	 * Build plain-text Before / After diff lines comparing two snapshots of a BankRecordLine
	 *
	 * @param  BankRecordLine $lineBefore Snapshot before modification
	 * @param  BankRecordLine $lineAfter  Line state after modification
	 * @param  Translate      $langs      Translation handler
	 * @return array<int,string>          Plain-text bullet lines describing changed fields
	 */
	protected function formatLineChangesForAction(BankRecordLine $lineBefore, BankRecordLine $lineAfter, Translate $langs)
	{
		$diffs = array();
		$beforePrefix = $langs->transnoentities('Before');
		$afterPrefix = $langs->transnoentities('After');

		$bdateBeforeKey = !empty($lineBefore->bdate) ? dol_print_date((int) $lineBefore->bdate, '%Y-%m-%d') : '';
		$bdateAfterKey = !empty($lineAfter->bdate) ? dol_print_date((int) $lineAfter->bdate, '%Y-%m-%d') : '';
		if ($bdateBeforeKey !== $bdateAfterKey) {
			$diffs[] = '- '.$langs->transnoentities('Date').': '.$beforePrefix.': '.(!empty($lineBefore->bdate) ? dol_print_date((int) $lineBefore->bdate, 'day') : '-')
				.' -> '.$afterPrefix.': '.(!empty($lineAfter->bdate) ? dol_print_date((int) $lineAfter->bdate, 'day') : '-');
		}

		$vdateBeforeKey = !empty($lineBefore->vdate) ? dol_print_date((int) $lineBefore->vdate, '%Y-%m-%d') : '';
		$vdateAfterKey = !empty($lineAfter->vdate) ? dol_print_date((int) $lineAfter->vdate, '%Y-%m-%d') : '';
		if ($vdateBeforeKey !== $vdateAfterKey) {
			$diffs[] = '- '.$langs->transnoentities('ValueDate').': '.$beforePrefix.': '.(!empty($lineBefore->vdate) ? dol_print_date((int) $lineBefore->vdate, 'day') : '-')
				.' -> '.$afterPrefix.': '.(!empty($lineAfter->vdate) ? dol_print_date((int) $lineAfter->vdate, 'day') : '-');
		}

		$amtBefore = (float) $lineBefore->amount;
		$amtAfter = (float) $lineAfter->amount;
		if (abs($amtBefore - $amtAfter) >= 0.0001) {
			$fmtBefore = ($amtBefore < 0 ? $langs->transnoentities('Debit').' -'.price(abs($amtBefore)) : $langs->transnoentities('Credit').' +'.price($amtBefore));
			$fmtAfter = ($amtAfter < 0 ? $langs->transnoentities('Debit').' -'.price(abs($amtAfter)) : $langs->transnoentities('Credit').' +'.price($amtAfter));
			$diffs[] = '- '.$langs->transnoentities('Amount').': '.$beforePrefix.': '.$fmtBefore.' -> '.$afterPrefix.': '.$fmtAfter;
		}

		$chgBefore = (float) ($lineBefore->charges_amount ?? 0.0);
		$chgAfter = (float) ($lineAfter->charges_amount ?? 0.0);
		if (abs($chgBefore - $chgAfter) >= 0.0001) {
			$diffs[] = '- '.$langs->transnoentities('LineCharges').': '.$beforePrefix.': '.price($chgBefore).' -> '.$afterPrefix.': '.price($chgAfter);
		}

		$stringPairs = array(
			array('Label',                $lineBefore->label,                 $lineAfter->label),
			array('Currency',             $lineBefore->original_currency,     $lineAfter->original_currency),
			array('IsoRef',               $lineBefore->end_to_end_id,         $lineAfter->end_to_end_id),
			array('AcctSvcrRef',          $lineBefore->acct_svcr_ref,         $lineAfter->acct_svcr_ref),
			array('MandateId',            $lineBefore->mandate_id,            $lineAfter->mandate_id),
			array('ChequeNumber',         $lineBefore->check_number,          $lineAfter->check_number),
			array('Counterparty',         $lineBefore->counterparty_name,     $lineAfter->counterparty_name),
			array('IBAN',                 $lineBefore->counterparty_iban,     $lineAfter->counterparty_iban),
			array('BIC',                  $lineBefore->counterparty_bic,      $lineAfter->counterparty_bic),
			array('Note',                 $lineBefore->note,                  $lineAfter->note),
			array('StructuredRemittance', $lineBefore->remittance_structured, $lineAfter->remittance_structured),
			array('BankTxCode',           $lineBefore->bank_tx_code,          $lineAfter->bank_tx_code),
			array('ProprietaryCode',      $lineBefore->proprietary_code,      $lineAfter->proprietary_code),
		);
		foreach ($stringPairs as $pair) {
			$valBefore = trim((string) ($pair[1] ?? ''));
			$valAfter = trim((string) ($pair[2] ?? ''));
			if ($valBefore !== $valAfter) {
				$diffs[] = '- '.$langs->transnoentities($pair[0]).': '.$beforePrefix.': '.($valBefore !== '' ? $valBefore : '-')
					.' -> '.$afterPrefix.': '.($valAfter !== '' ? $valAfter : '-');
			}
		}

		$socBefore = (int) ($lineBefore->fk_soc ?? 0);
		$socAfter = (int) ($lineAfter->fk_soc ?? 0);
		if ($socBefore !== $socAfter) {
			$diffs[] = '- '.$langs->transnoentities('ThirdParty').': '.$beforePrefix.': '.($socBefore > 0 ? '#'.$socBefore : '-')
				.' -> '.$afterPrefix.': '.($socAfter > 0 ? '#'.$socAfter : '-');
		}

		$bankBefore = (int) ($lineBefore->fk_bank ?? 0);
		$bankAfter = (int) ($lineAfter->fk_bank ?? 0);
		if ($bankBefore !== $bankAfter) {
			$diffs[] = '- '.$langs->transnoentities('BankEntry').': '.$beforePrefix.': '.($bankBefore > 0 ? '#'.$bankBefore : '-')
				.' -> '.$afterPrefix.': '.($bankAfter > 0 ? '#'.$bankAfter : '-');
		}

		if ((int) $lineBefore->status !== (int) $lineAfter->status) {
			$statusBefore = trim(strip_tags(html_entity_decode((string) $lineBefore->getLibStatut(0), ENT_QUOTES, 'UTF-8')));
			$statusAfter = trim(strip_tags(html_entity_decode((string) $lineAfter->getLibStatut(0), ENT_QUOTES, 'UTF-8')));
			$diffs[] = '- '.$langs->transnoentities('Status').': '.$beforePrefix.': '.$statusBefore.' -> '.$afterPrefix.': '.$statusAfter;
		}

		return $diffs;
	}
}
