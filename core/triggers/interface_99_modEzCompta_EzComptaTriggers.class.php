<?php
/* Copyright (C) 2026 Laurent MAGNIN <laurent.magnin@evarisk.com>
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
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/triggers/interface_99_modEzCompta_EzComptaTriggers.class.php
 * \ingroup ezcompta
 * \brief   Trigger file for EzCompta (completes Dolibarr ActionsAuto for draft BankRecord modifications)
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * Trigger handler for EzCompta module
 */
class InterfaceEzComptaTriggers extends DolibarrTriggers
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;

		$this->name = preg_replace('/^Interface/i', '', get_class($this));
		$this->family = 'financial';
		$this->description = 'EzCompta triggers to record draft bank statement modifications in agenda.';
		$this->version = '23.0.1';
		$this->picto = 'ezcompta@ezcompta';
	}

	/**
	 * Function called when a Dolibarr business event is done.
	 * Dolibarr's interface_50_modAgenda_ActionsAuto handles all EZCOMPTA_BANKRECORD_* triggers
	 * controlled by MAIN_AGENDA_ACTIONAUTO_* except *_MODIFY while status is draft (0).
	 * This trigger records that draft MODIFY case when enabled in agenda setup, avoiding duplicates.
	 *
	 * @param  string       $action Event action code
	 * @param  CommonObject $object Object
	 * @param  User         $user   Object user
	 * @param  Translate    $langs  Object langs
	 * @param  Conf         $conf   Object conf
	 * @return int                  Return integer <0 if KO, 0 if no triggered ran, >0 if OK
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('ezcompta') || !isModEnabled('agenda')) {
			return 0;
		}

		if (!($object instanceof BankRecord)) {
			return 0;
		}

		// ActionsAuto skips *_MODIFY (including *_MODIFYLINE) when object status is draft (0); handle that case here if enabled
		if (!in_array($action, array('EZCOMPTA_BANKRECORD_MODIFY', 'EZCOMPTA_BANKRECORD_MODIFYLINE'), true) || !empty($object->status)) {
			return 0;
		}

		if (!getDolGlobalString('MAIN_AGENDA_ACTIONAUTO_'.$action)) {
			return 0;
		}

		if (empty($object->actionmsg2) || empty($object->actionmsg)) {
			$object->prepareActionMessage($action);
		}

		dol_syslog("Trigger '".$this->name."' for action '".$action."' launched by ".__FILE__.". id=".$object->id);

		require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';
		$now = dol_now();
		$actioncomm = new ActionComm($this->db);
		$actioncomm->elementtype = 'bankrecord@ezcompta';
		$actioncomm->fk_element = (int) $object->id;
		$actioncomm->type_code = 'AC_OTH_AUTO';
		$actioncomm->code = 'AC_'.$action;
		$actioncomm->label = $object->actionmsg2;
		$actioncomm->note_private = $object->actionmsg;
		$actioncomm->datep = $now;
		$actioncomm->datef = $now;
		$actioncomm->durationp = 0;
		$actioncomm->percentage = -1;
		$actioncomm->authorid = $user->id;
		$actioncomm->userownerid = $user->id;

		$res = $actioncomm->create($user);
		if ($res < 0) {
			$this->error = $actioncomm->error;
			$this->errors = $actioncomm->errors;
			return -1;
		}

		unset($object->actionmsg, $object->actionmsg2);
		return 1;
	}
}
