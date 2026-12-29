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
	#bankstatement-documents table.liste td.tdoverflowmax500 {
		max-width: none !important;
		overflow: visible !important;
		white-space: nowrap;
	}
	#bankstatement-documents table.liste td.tdoverflowmax500 > a:not(.pictopreview) {
		display: inline-block;
		max-width: clamp(160px, 24vw, 320px);
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		vertical-align: middle;
	}
	#bankstatement-documents table.liste td.tdoverflowmax500 > a.pictopreview {
		display: inline-block;
		vertical-align: middle;
		margin-left: 4px;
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

/**
 * Load all open and reconcilable bank accounts (clos = 0 AND rappro = 1).
 *
 * @param  DoliDB                    $db Database handler
 * @return array<int,stdClass>       Associative array keyed by bank account rowid
 */
function ezcomptaLoadReconcilableAccounts($db)
{
	$accounts = array();
	$sql = "SELECT rowid, ref, label, bank, iban_prefix, number";
	$sql .= " FROM ".MAIN_DB_PREFIX."bank_account";
	$sql .= " WHERE entity IN (".getEntity('bank_account').")";
	$sql .= " AND clos = 0 AND rappro = 1";
	$sql .= " ORDER BY label ASC, rowid ASC";

	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$acc_txt = trim((string) $obj->label);
			if (!empty($obj->bank) && strcasecmp(trim((string) $obj->bank), $acc_txt) !== 0) {
				$acc_txt = ($acc_txt !== '' ? $acc_txt.' - ' : '').trim((string) $obj->bank);
			}
			if ($acc_txt === '') {
				$acc_txt = (string) $obj->ref;
			}
			$iban_clean = preg_replace('/\s+/', '', (string) $obj->iban_prefix);
			if (strlen($iban_clean) >= 4) {
				$acc_txt .= ' - ...'.substr($iban_clean, -4);
			}
			$obj->display_name = $acc_txt;
			$accounts[(int) $obj->rowid] = $obj;
		}
		$db->free($resql);
	}

	return $accounts;
}

/**
 * Return SQL WHERE condition distinguishing imported bank lines (OFX, CAMT.053, CSV, external import)
 * from lines created manually on a bank statement in llx_bank_import.
 *
 * @param  string $alias Optional table alias (e.g. 'bi')
 * @return string        SQL boolean expression wrapped in parentheses
 */
function ezcomptaGetImportedBankLineSqlCondition($alias = '')
{
	$p = ($alias !== '') ? $alias.'.' : '';
	return "(".$p."import_key IS NOT NULL OR ".$p."fitid IS NOT NULL OR ".$p."datas IS NOT NULL OR ".$p."fk_bank_record_import IS NOT NULL OR ".$p."date_scraped IS NOT NULL OR ".$p."record_type_origin IS NOT NULL)";
}

/**
 * Determine the origin metadata of a llx_bank_import row or BankRecordLine
 * (external bank import vs manual bank statement entry).
 *
 * @param  object    $line  BankRecordLine or stdClass row from llx_bank_import
 * @param  Translate $langs Translation handler
 * @return array{is_import:bool,code:string,label:string,title:string,css:string,icon:string}
 */
function ezcomptaGetBankLineOriginInfo($line, $langs)
{
	$importKey = isset($line->import_key) ? trim((string) $line->import_key) : '';
	$fitid = isset($line->fitid) ? trim((string) $line->fitid) : '';
	$datas = isset($line->datas) ? trim((string) $line->datas) : '';
	$fkRecImp = isset($line->fk_bank_record_import) ? (int) $line->fk_bank_record_import : 0;
	$dateScraped = isset($line->date_scraped) ? $line->date_scraped : null;
	$recTypeOrig = isset($line->record_type_origin) ? strtoupper(trim((string) $line->record_type_origin)) : '';
	$bankTxCode = isset($line->bank_tx_code) ? trim((string) $line->bank_tx_code) : '';

	$isImport = ($importKey !== '' || $fitid !== '' || $datas !== '' || $fkRecImp > 0 || !empty($dateScraped) || $recTypeOrig !== '');
	if (!$isImport) {
		return array(
			'is_import' => false,
			'code'      => 'STATEMENT',
			'label'     => $langs->transnoentities("OriginBankStatement"),
			'title'     => $langs->transnoentities("OriginBankStatement"),
			'css'       => 'badge-secondary',
			'icon'      => 'fa-file-invoice-dollar',
		);
	}

	if ($recTypeOrig === 'CSV') {
		$code = 'CSV';
		$label = $langs->transnoentities("OriginImportCsv");
		$icon = 'fa-file-csv';
	} elseif ($fitid !== '' || ($datas !== '' && strpos($datas, '<STMTTRN>') !== false)) {
		$code = 'OFX';
		$label = $langs->transnoentities("OriginImportOfx");
		$icon = 'fa-file-import';
	} elseif (($datas !== '' && (strpos($datas, '<Ntry') !== false || strpos($datas, '<TxDtls') !== false)) || $bankTxCode !== '') {
		$code = 'CAMT053';
		$label = $langs->transnoentities("OriginImportCamt053");
		$icon = 'fa-file-code';
	} else {
		$code = 'IMPORT';
		$label = $langs->transnoentities("OriginImportGeneric");
		$icon = 'fa-file-import';
	}

	$title = $langs->transnoentities("OriginBankImport").' ('.$code.')';
	if ($importKey !== '') {
		$title .= ' - Lot '.$importKey;
	}

	return array(
		'is_import' => true,
		'code'      => $code,
		'label'     => $label,
		'title'     => $title,
		'css'       => 'badge-info',
		'icon'      => $icon,
	);
}

/**
 * Render an HTML origin badge distinguishing imported lines from statement-entered lines.
 *
 * @param  object    $line  BankRecordLine or stdClass row from llx_bank_import
 * @param  Translate $langs Translation handler
 * @return string           HTML badge
 */
function ezcomptaGetBankLineOriginBadgeHtml($line, $langs)
{
	$info = ezcomptaGetBankLineOriginInfo($line, $langs);
	return '<span class="badge '.$info['css'].' font-small" title="'.dol_escape_htmltag($info['title']).'">'
		.'<span class="fas '.$info['icon'].' paddingright"></span>'.dol_escape_htmltag($info['label'])
		.'</span>';
}

/**
 * Render the multi-account 12-month summary matrix dashboard (reconcilable accounts x fiscal months).
 *
 * @param  DoliDB                    $db                    Database handler
 * @param  Translate                 $langs                 Translation object
 * @param  array<int,stdClass>       $reconcilable_accounts Open reconcilable accounts keyed by rowid
 * @param  array<int,array<string,mixed>> $fiscal_periods   12 fiscal periods from bankstatement_dashboard.php
 * @param  int                       $year                  Selected fiscal year
 * @param  int                       $selected_account_id   Currently expanded bank account ID
 * @return void
 */
function ezcomptaRenderMonthlyMatrix($db, $langs, $reconcilable_accounts, $fiscal_periods, $year, $selected_account_id)
{
	if (empty($reconcilable_accounts)) {
		print '<div class="warning">'.$langs->trans("NoReconcilableBankAccount").'</div>';
		return;
	}

	$account_ids = array_map('intval', array_keys($reconcilable_accounts));
	$in_accounts = implode(',', $account_ids);
	$first_dt = $fiscal_periods[0]['dt_start'];
	$last_dt = $fiscal_periods[count($fiscal_periods) - 1]['dt_end'];
	$now = dol_now();
	$current_ym = dol_print_date($now, '%Y-%m');

	// 1. Fetch BankRecords for all reconcilable accounts over the fiscal year
	$matrix_records = array();
	$sql_rec = "SELECT rowid, ref, fk_bank, dt_from, dt_to, opening_balance, closing_balance, nb_operations, status,";
	$sql_rec .= " DATE_FORMAT(dt_to, '%Y-%m') as ym";
	$sql_rec .= " FROM ".MAIN_DB_PREFIX."bank_record";
	$sql_rec .= " WHERE fk_bank IN (".$in_accounts.")";
	$sql_rec .= " AND dt_to >= '".$db->idate($first_dt)."' AND dt_to <= '".$db->idate($last_dt)."'";
	$sql_rec .= " ORDER BY dt_to ASC";
	$res_rec = $db->query($sql_rec);
	if ($res_rec) {
		while ($obj_r = $db->fetch_object($res_rec)) {
			$fk_b = (int) $obj_r->fk_bank;
			$matrix_records[$fk_b][$obj_r->ym] = $obj_r;
		}
		$db->free($res_rec);
	}

	// 2. Compute line stats per BankRecord using BankRecord::getCalculatedStats() (single source of truth)
	$line_stats = array();
	foreach ($matrix_records as $fk_b => $months_map) {
		foreach ($months_map as $ym_key => $obj_r) {
			$rec_calc = new BankRecord($db);
			$rec_calc->id = (int) $obj_r->rowid;
			$rec_calc->opening_balance = $obj_r->opening_balance !== null ? (float) $obj_r->opening_balance : null;
			$rec_calc->closing_balance = $obj_r->closing_balance !== null ? (float) $obj_r->closing_balance : null;
			$rec_stats = $rec_calc->getCalculatedStats();
			$line_stats[(int) $obj_r->rowid] = array(
				'nb_lines' => (int) $rec_stats['nb_operations'],
				'gap'      => ($rec_calc->opening_balance !== null && $rec_calc->closing_balance !== null) ? (float) $rec_stats['gap'] : null,
			);
		}
	}

	// 3. Imported lines summary by account and month (excluding manual statement lines)
	$imp_matrix = array();
	$sql_imp = "SELECT id_account, DATE_FORMAT(bdate, '%Y-%m') as ym, COUNT(rowid) as total_imp";
	$sql_imp .= " FROM ".MAIN_DB_PREFIX."bank_import";
	$sql_imp .= " WHERE id_account IN (".$in_accounts.")";
	$sql_imp .= " AND deleted_date IS NULL";
	$sql_imp .= " AND ".ezcomptaGetImportedBankLineSqlCondition();
	$sql_imp .= " AND bdate >= '".$db->idate($first_dt)."' AND bdate <= '".$db->idate($last_dt)."'";
	$sql_imp .= " GROUP BY id_account, ym";
	$res_imp = $db->query($sql_imp);
	if ($res_imp) {
		while ($obj_i = $db->fetch_object($res_imp)) {
			$imp_matrix[(int) $obj_i->id_account][$obj_i->ym] = (int) $obj_i->total_imp;
		}
		$db->free($res_imp);
	}

	// 4. Dolibarr bank lines summary by account and month
	$bank_matrix = array();
	$sql_bank = "SELECT fk_account, DATE_FORMAT(datev, '%Y-%m') as ym, COUNT(rowid) as total_bank";
	$sql_bank .= " FROM ".MAIN_DB_PREFIX."bank";
	$sql_bank .= " WHERE fk_account IN (".$in_accounts.")";
	$sql_bank .= " AND datev >= '".$db->idate($first_dt)."' AND datev <= '".$db->idate($last_dt)."'";
	$sql_bank .= " GROUP BY fk_account, ym";
	$res_bank = $db->query($sql_bank);
	if ($res_bank) {
		while ($obj_b = $db->fetch_object($res_bank)) {
			$bank_matrix[(int) $obj_b->fk_account][$obj_b->ym] = (int) $obj_b->total_bank;
		}
		$db->free($res_bank);
	}

	// Render overview matrix
	print '<style>
	.ezc-matrix-wrap { margin-bottom: 18px; }
	.ezc-matrix-table th, .ezc-matrix-table td { vertical-align: middle; padding: 4px !important; }
	.ezc-matrix-row-selected { background-color: #f0f6ff !important; }
	.ezc-matrix-row-selected td:first-child { border-left: 3px solid #263c5c; }
	.ezc-cell-box {
		display: block;
		border-radius: 5px;
		padding: 5px 6px;
		font-size: 11px;
		line-height: 1.35;
		text-decoration: none !important;
		color: #222;
		border: 1px solid #d9dee6;
		background: #f9fafb;
		min-width: 96px;
		transition: transform 0.1s ease, box-shadow 0.1s ease;
	}
	.ezc-cell-box:hover { transform: translateY(-1px); box-shadow: 0 2px 6px rgba(0,0,0,0.08); }
	.ezc-box-ok { background: #eefaf2; border-color: #25a580; border-left-width: 3px; }
	.ezc-box-draft { background: #eef5ff; border-color: #3b82f6; border-left-width: 3px; }
	.ezc-box-warn { background: #fef2f2; border-color: #dc2626; border-left-width: 3px; }
	.ezc-box-todo { background: #fffbeb; border-color: #d97706; border-style: dashed; }
	.ezc-box-empty { background: #fafafa; border-color: #eceff4; color: #999; text-align: center; }
	.ezc-cell-head { font-weight: 600; display: flex; justify-content: space-between; align-items: center; margin-bottom: 2px; border-bottom: 1px solid rgba(0,0,0,0.06); padding-bottom: 2px; }
	.ezc-cell-line { display: flex; justify-content: space-between; gap: 4px; white-space: nowrap; }
	.ezc-cell-lbl { color: #666; }
	.ezc-cell-val { font-weight: 600; font-variant-numeric: tabular-nums; }
	.ezc-val-ok { color: #16794f; }
	.ezc-val-err { color: #c02626; }
	</style>';

	print '<div class="ezc-matrix-wrap">';
	print load_fiche_titre($langs->trans("AllReconcilableAccountsOverview"), '', 'fa-table');
	print '<div class="div-table-responsive">';
	print '<table class="tagtable liste centpercent ezc-matrix-table">';
	print '<tr class="liste_titre">';
	print '<th class="liste_titre center width40">'.$langs->trans("Id").'</th>';
	print '<th class="liste_titre" style="min-width:140px;">'.$langs->trans("Bank").'</th>';
	foreach ($fiscal_periods as $period) {
		$short_m = $langs->trans("MonthShort".sprintf('%02d', $period['cal_month']));
		$short_y = substr((string) $period['cal_year'], -2);
		print '<th class="liste_titre center">'.dol_escape_htmltag($short_m).' '.$short_y.'</th>';
	}
	print '</tr>';

	foreach ($reconcilable_accounts as $acc_id => $acc) {
		$is_selected = ($acc_id == $selected_account_id);
		$row_class = 'oddeven'.($is_selected ? ' ezc-matrix-row-selected' : '');
		$select_url = dol_buildpath('/ezcompta/bankstatement_dashboard.php', 1).'?mainmenu=accountancy&account_id='.$acc_id.'&year='.(int) $year;
		$acc_title = !empty($acc->bank) && strcasecmp((string) $acc->bank, (string) $acc->label) !== 0
			? $acc->label.' - '.$acc->bank
			: $acc->label;

		print '<tr class="'.$row_class.'">';
		print '<td class="center bold"><a href="'.$select_url.'">'.$acc_id.'</a></td>';
		print '<td class="tdoverflowmax200">';
		print '<a href="'.$select_url.'" class="bold" title="'.dol_escape_htmltag($acc->display_name).'">';
		print '<span class="fas fa-university paddingright opacitymedium"></span>'.dol_escape_htmltag($acc_title);
		print '</a>';
		if ($is_selected) {
			print ' <span class="badge badge-status4 font-small">&#9660;</span>';
		}
		print '</td>';

		foreach ($fiscal_periods as $period) {
			$ym = $period['key'];
			print '<td>';
			if (isset($matrix_records[$acc_id][$ym])) {
				$rec = $matrix_records[$acc_id][$ym];
				$st = isset($line_stats[(int) $rec->rowid]) ? $line_stats[(int) $rec->rowid] : array('nb_lines' => 0, 'gap' => null);
				$nb_lines = $st['nb_lines'];
				$gap = $st['gap'];
				$has_gap = ($gap !== null && abs($gap) >= 0.001);
				$ops_mismatch = (!empty($rec->nb_operations) && (int) $rec->nb_operations > 0 && $nb_lines != (int) $rec->nb_operations);
				$is_valid = ((int) $rec->status === BankRecord::STATUS_VALIDATED || (int) $rec->status === BankRecord::STATUS_RECONCILED);

				if ($has_gap || $ops_mismatch) {
					$box_cls = 'ezc-box-warn';
					$icon_html = '<span class="fas fa-exclamation-triangle ezc-val-err"></span>';
				} elseif ($is_valid) {
					$box_cls = 'ezc-box-ok';
					$icon_html = '<span class="fas fa-check-circle ezc-val-ok"></span>';
				} else {
					$box_cls = 'ezc-box-draft';
					$icon_html = '<span class="fas fa-pencil-alt" style="color:#2563eb;"></span>';
				}

				$card_url = dol_buildpath('/ezcompta/bankstatement_card.php', 1).'?mainmenu=accountancy&id='.$rec->rowid;
				$ops_str = (!empty($rec->nb_operations) && (int) $rec->nb_operations > 0)
					? $nb_lines.'/'.(int) $rec->nb_operations
					: (string) $nb_lines;
				$tooltip = $rec->ref.' | '.$period['month_name'].' | Opé: '.$ops_str
					.' | S.Ini: '.($rec->opening_balance !== null ? price($rec->opening_balance) : '-')
					.' | S.Fin: '.($rec->closing_balance !== null ? price($rec->closing_balance) : '-')
					.' | Écart: '.($gap !== null ? price($gap) : '-');

				print '<a href="'.$card_url.'" class="ezc-cell-box '.$box_cls.'" title="'.dol_escape_htmltag($tooltip).'">';
				print '<div class="ezc-cell-head"><span>'.$langs->trans("OpsShort").': '.$ops_str.'</span>'.$icon_html.'</div>';
				print '<div class="ezc-cell-line"><span class="ezc-cell-lbl">'.$langs->trans("OpeningShort").'</span><span class="ezc-cell-val">'.($rec->opening_balance !== null ? price($rec->opening_balance, 0, $langs, 1, -1, 2) : '&mdash;').'</span></div>';
				print '<div class="ezc-cell-line"><span class="ezc-cell-lbl">'.$langs->trans("EndingShort").'</span><span class="ezc-cell-val">'.($rec->closing_balance !== null ? price($rec->closing_balance, 0, $langs, 1, -1, 2) : '&mdash;').'</span></div>';
				if ($gap !== null) {
					$gap_cls = $has_gap ? 'ezc-val-err' : 'ezc-val-ok';
					print '<div class="ezc-cell-line"><span class="ezc-cell-lbl">'.$langs->trans("GapShort").'</span><span class="ezc-cell-val '.$gap_cls.'">'.price($gap, 0, $langs, 1, -1, 2).'</span></div>';
				} else {
					print '<div class="ezc-cell-line"><span class="ezc-cell-lbl">'.$langs->trans("GapShort").'</span><span class="ezc-cell-val">&mdash;</span></div>';
				}
				print '</a>';
			} else {
				$nb_imp = isset($imp_matrix[$acc_id][$ym]) ? $imp_matrix[$acc_id][$ym] : 0;
				$nb_bank = isset($bank_matrix[$acc_id][$ym]) ? $bank_matrix[$acc_id][$ym] : 0;
				$create_url = dol_buildpath('/ezcompta/bankstatement_card.php', 1).'?mainmenu=accountancy&action=create&fk_bank='.$acc_id
					.'&dt_fromday=1'
					.'&dt_frommonth='.(int) $period['cal_month']
					.'&dt_fromyear='.(int) $period['cal_year']
					.'&dt_today='.(int) dol_print_date($period['dt_end'], '%d', 'tzserver')
					.'&dt_tomonth='.(int) $period['cal_month']
					.'&dt_toyear='.(int) $period['cal_year'];

				$is_future = ($ym > $current_ym);

				if (!$is_future || $nb_imp > 0 || $nb_bank > 0) {
					print '<a href="'.$create_url.'" class="ezc-cell-box ezc-box-todo" title="'.dol_escape_htmltag($period['month_name'].' — '.$langs->trans("ToCreate")).'">';
					print '<div class="ezc-cell-head"><span style="color:#b45309;">'.$langs->trans("ToCreate").'</span><span class="fas fa-plus" style="color:#b45309;"></span></div>';
					if ($nb_imp > 0) {
						print '<div class="ezc-cell-line"><span class="ezc-cell-lbl">'.$langs->trans("ImpShort").'</span><span class="ezc-cell-val">'.$nb_imp.'</span></div>';
					}
					if ($nb_bank > 0) {
						print '<div class="ezc-cell-line"><span class="ezc-cell-lbl">'.$langs->trans("DolShort").'</span><span class="ezc-cell-val">'.$nb_bank.'</span></div>';
					}
					if ($nb_imp == 0 && $nb_bank == 0) {
						print '<div class="ezc-cell-line"><span class="ezc-cell-lbl">'.$langs->trans("OpsShort").'</span><span class="ezc-cell-val opacitymedium">0</span></div>';
					}
					print '</a>';
				} else {
					print '<a href="'.$create_url.'" class="ezc-cell-box ezc-box-empty" title="'.dol_escape_htmltag($period['month_name'].' — '.$langs->trans("Upcoming")).'">&mdash;</a>';
				}
			}
			print '</td>';
		}
		print '</tr>';
	}

	print '</table>';
	print '</div>';
	print '</div>';
}
