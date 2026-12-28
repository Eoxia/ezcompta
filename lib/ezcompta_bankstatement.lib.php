<?php
/* Copyright (C) 2026		Florian Henry				<florian.henry@scopen.fr>
 * Copyright (C) 2026		Laurent MAGNIN				<laurent.magnin@evarisk.com>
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
 * \file    lib/ezcompta_bankstatement.lib.php
 * \ingroup ezcompta
 * \brief   Library files with common functions for BankStatement
 */

/**
 * Prepare array of tabs for BankStatement / BankRecord
 *
 * @param	BankRecord|BankStatement	$object					BankStatement or BankRecord
 * @return 	array<array{string,string,string}>	Array of tabs
 */
function bankstatementPrepareHead($object)
{
	global $db, $langs, $conf;

	$langs->load("ezcompta@ezcompta");

	$showtabofpagecontact = 0;
	$showtabofpagenote = 1;
	$showtabofpagedocument = 1;
	$showtabofpageagenda = 1;

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/ezcompta/bankstatement_card.php", 1).'?mainmenu=accountancy&id='.$object->id;
	$head[$h][1] = $langs->trans("BankStatement");
	$head[$h][2] = 'card';
	$h++;

	if ($showtabofpagedocument) {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';

		$upload_dir = '';
		if (!empty($object->fk_bank) && !empty($conf->bank->dir_output)) {
			$upload_dir = $conf->bank->dir_output.'/'.$object->fk_bank.'/statement/'.$object->id;
		}
		if (empty($upload_dir) || !is_dir($upload_dir)) {
			$upload_dir = $conf->ezcompta->dir_output."/bankstatement/".$object->id;
		}

		$nbFiles = is_dir($upload_dir) ? count(dol_dir_list($upload_dir, 'files', 0, '', '(\.meta|_preview.*\.png)$')) : 0;
		$nbLinks = Link::count($db, $object->element, $object->id);
		$head[$h][0] = dol_buildpath("/ezcompta/bankstatement_document.php", 1).'?mainmenu=accountancy&id='.$object->id;
		$head[$h][1] = $langs->trans('Documents');
		if (($nbFiles + $nbLinks) > 0) {
			$head[$h][1] .= '<span class="badge marginleftonlyshort">'.($nbFiles + $nbLinks).'</span>';
		}
		$head[$h][2] = 'document';
		$h++;
	}

	if ($showtabofpagenote) {
		$nbNotes = (!empty($object->note_private) ? 1 : 0) + (!empty($object->note_public) ? 1 : 0);
		$head[$h][0] = dol_buildpath("/ezcompta/bankstatement_note.php", 1).'?mainmenu=accountancy&id='.$object->id;
		$head[$h][1] = $langs->trans('Notes');
		if ($nbNotes > 0) {
			$head[$h][1] .= '<span class="badge marginleftonlyshort">'.$nbNotes.'</span>';
		}
		$head[$h][2] = 'note';
		$h++;
	}

	if ($showtabofpageagenda) {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
		$nbEvent = 0;
		if (isModEnabled('agenda')) {
			$sql = "SELECT COUNT(id) as nb FROM ".MAIN_DB_PREFIX."actioncomm";
			$sql .= " WHERE fk_element = ".((int) $object->id);
			$sql .= " AND elementtype IN ('".$db->escape($object->element.'@'.$object->module)."', '".$db->escape($object->element)."')";
			$sql .= " AND entity IN (".getEntity('agenda').")";
			$resql = $db->query($sql);
			if ($resql) {
				$obj = $db->fetch_object($resql);
				if ($obj) {
					$nbEvent = (int) $obj->nb;
				}
				$db->free($resql);
			}
		}
		$head[$h][0] = dol_buildpath("/ezcompta/bankstatement_agenda.php", 1).'?mainmenu=accountancy&id='.$object->id;
		$head[$h][1] = $langs->trans("Events");
		if ($nbEvent > 0) {
			$head[$h][1] .= '<span class="badge marginleftonlyshort">'.$nbEvent.'</span>';
		}
		$head[$h][2] = 'agenda';
		$h++;
	}

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'bankstatement@ezcompta');
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'bankstatement@ezcompta', 'remove');

	return $head;
}

/**
 * Format a clickable bank account link showing label, bank name and last 4 IBAN digits
 * with a full non-AJAX tooltip (avoiding Dolibarr's "tocomplete" placeholder).
 *
 * @param  Account $account Loaded Dolibarr bank account object
 * @return string           Formatted HTML link
 */
function ezcomptaFormatBankAccountLink($account)
{
	if (empty($account) || empty($account->id)) {
		return '';
	}

	$parts = array();
	$label = trim((string) $account->label);
	$bank = trim((string) $account->bank);
	if ($label !== '') {
		$parts[] = $label;
	}
	if ($bank !== '' && strcasecmp($bank, $label) !== 0) {
		$parts[] = $bank;
	}
	$text = !empty($parts) ? implode(' - ', $parts) : (string) $account->ref;

	$iban_raw = preg_replace('/\s+/', '', (string) (!empty($account->iban) ? $account->iban : (!empty($account->iban_prefix) ? $account->iban_prefix : '')));
	if (strlen($iban_raw) >= 4) {
		$text .= ' &ndash; &hellip;'.substr($iban_raw, -4);
	}

	$tooltip = implode($account->getTooltipContentArray(array('nofetch' => 1)));
	$url = DOL_URL_ROOT.'/compta/bank/card.php?id='.((int) $account->id);
	$picto = img_object('', ($account->picto ? $account->picto : 'account'), 'class="paddingright"');

	return '<a href="'.$url.'" title="'.dolPrintHTMLForAttribute($tooltip).'" class="classfortooltip">'.$picto.dol_escape_htmltag($text).'</a>';
}

/**
 * Format adjacent statement balance continuity HTML (for view and form inputs)
 *
 * @param  BankRecord|null $adj_statement   Adjacent statement (previous or next)
 * @param  float|null      $adj_balance     Closing balance of previous or opening balance of next
 * @param  float|null      $current_balance Current statement balance to compare against
 * @param  string          $empty_label     Translation label when no adjacent statement exists
 * @param  string          $input_selector  Optional jQuery/DOM input name to copy $adj_balance into
 * @return string                           HTML snippet
 */
function ezcomptaFormatContinuityHtml($adj_statement, $adj_balance, $current_balance, $empty_label, $input_selector = '')
{
	global $langs;

	if ($adj_statement === null) {
		return '<span class="opacitymedium font-small">'.$langs->trans($empty_label).'</span>';
	}

	$out = $adj_statement->getNomUrl(1);
	if ($adj_balance !== null) {
		$out .= ' <span class="opacitymedium">('.price($adj_balance).')</span>';
		if ($current_balance !== null) {
			$diff = round((float) $current_balance - (float) $adj_balance, 2);
			if (abs($diff) < 0.001) {
				$out .= ' <span class="badge badge-status4 font-small"><span class="fas fa-check"></span></span>';
			} else {
				$out .= ' <span class="badge badge-status8 font-small bold"><span class="fas fa-exclamation-triangle paddingright"></span>'.price($diff).'</span>';
			}
		}
		if ($input_selector !== '') {
			$num_val = price2num($adj_balance);
			$out .= ' <button type="button" class="button button-small" onclick="var inp=document.querySelector(\'input[name=\\\''.dol_escape_js($input_selector).'\\\']\'); if(inp){inp.value=\''.dol_escape_js((string) $num_val).'\';}">'.$langs->trans("ApplyBalance").'</button>';
		}
	}

	return $out;
}

/**
 * Print standard HTML5 drag-and-drop enhancement for Dolibarr form_attach_new_file()
 *
 * @return void
 */
function ezcomptaPrintDragAndDropUploadScript()
{
	global $langs;

	$langs->load("ezcompta@ezcompta");
	$drop_text = dol_escape_js($langs->transnoentities("DragAndDropFileHere"));

	print '<style>
	.ezc-dropzone {
		border: 2px dashed #b5c3d6;
		border-radius: 6px;
		padding: 12px 16px;
		margin-top: 8px;
		margin-bottom: 10px;
		background: #fafbfd;
		text-align: center;
		color: #556;
		transition: background-color 0.15s ease, border-color 0.15s ease;
		cursor: pointer;
	}
	.ezc-dropzone.ezc-dropzone-active {
		border-color: #263c5c;
		background: #eef4fc;
		color: #263c5c;
	}
	</style>';
	print '<script>
	jQuery(function($) {
		$(".divattachnewfile").removeClass("hidden");
		$(".formattachnewfile").each(function() {
			var $container = $(this);
			var $form = $container.find("form#formuserfile, form").first();
			var $fileInput = $form.find("input[type=\'file\']").first();
			var $submitBtn = $form.find("input[name=\'sendit\']").first();
			if (!$form.length || !$fileInput.length || $fileInput.prop("disabled")) {
				return;
			}
			var $drop = $("<div class=\"ezc-dropzone\"><span class=\"fas fa-cloud-upload-alt paddingright\"></span>'.$drop_text.'</div>");
			$form.append($drop);
			$drop.on("click", function() {
				$fileInput.trigger("click");
			});
			$drop.on("dragenter dragover", function(e) {
				e.preventDefault();
				e.stopPropagation();
				$drop.addClass("ezc-dropzone-active");
			});
			$drop.on("dragleave dragend", function(e) {
				e.preventDefault();
				e.stopPropagation();
				$drop.removeClass("ezc-dropzone-active");
			});
			$drop.on("drop", function(e) {
				e.preventDefault();
				e.stopPropagation();
				$drop.removeClass("ezc-dropzone-active");
				var dt = e.originalEvent && e.originalEvent.dataTransfer;
				if (!dt || !dt.files || !dt.files.length) {
					return;
				}
				try {
					var transfer = new DataTransfer();
					for (var i = 0; i < dt.files.length; i++) {
						transfer.items.add(dt.files[i]);
					}
					$fileInput[0].files = transfer.files;
				} catch (err) {
					$fileInput[0].files = dt.files;
				}
				if ($submitBtn.length) {
					$submitBtn.trigger("click");
				} else {
					$form.trigger("submit");
				}
			});
		});
	});
	</script>';
}
