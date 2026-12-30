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
	} elseif ($recTypeOrig === 'MANUAL') {
		$code = 'MANUAL';
		$label = $langs->transnoentities("OriginImportManual");
		$icon = 'fa-pencil-alt';
	} elseif ($recTypeOrig === 'FROM_STATEMENT') {
		$code = 'FROM_STATEMENT';
		$label = $langs->transnoentities("OriginImportFromStatement");
		$icon = 'fa-copy';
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
				$is_locked = ((int) $rec->status === BankRecord::STATUS_LOCKED);
				$is_valid = ((int) $rec->status === BankRecord::STATUS_VALIDATED || (int) $rec->status === BankRecord::STATUS_RECONCILED || $is_locked);

				if ($has_gap || $ops_mismatch) {
					$box_cls = 'ezc-box-warn';
					$icon_html = '<span class="fas fa-exclamation-triangle ezc-val-err"></span>';
				} elseif ($is_locked) {
					$box_cls = 'ezc-box-ok';
					$icon_html = '<span class="fas fa-lock ezc-val-ok" title="'.dol_escape_htmltag($langs->trans("Locked")).'"></span>';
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

/**
 * Compute signed amount (+ credit, - debit) from a llx_bank_import row object.
 *
 * @param  stdClass $obj Row object from llx_bank_import
 * @return float
 */
function ezcomptaSignedImportAmount($obj)
{
	$deb = abs((float) $obj->amount_debit);
	$crd = abs((float) $obj->amount_credit);
	if ($crd > 0 || $deb > 0) {
		return (float) ($crd - $deb);
	}
	return isset($obj->original_amount) && $obj->original_amount !== null ? (float) $obj->original_amount : 0.0;
}

/**
 * Extract the best ISO / bank transaction reference string from a llx_bank_import row.
 *
 * @param  stdClass $obj Row object from llx_bank_import
 * @return string
 */
function ezcomptaLineIsoRef($obj)
{
	if (!empty($obj->end_to_end_id)) {
		return (string) $obj->end_to_end_id;
	}
	if (!empty($obj->acct_svcr_ref)) {
		return (string) $obj->acct_svcr_ref;
	}
	if (!empty($obj->fitid)) {
		return (string) $obj->fitid;
	}
	if (!empty($obj->check_number)) {
		return (string) $obj->check_number;
	}
	return '';
}

/**
 * Check whether a llx_bank_import row originated from a bank import (OFX/CAMT/CSV/MANUAL).
 *
 * @param  stdClass $obj Row object from llx_bank_import
 * @return bool
 */
function ezcomptaIsImportedLineObject($obj)
{
	return (!empty($obj->import_key) || !empty($obj->fitid) || !empty($obj->datas) || !empty($obj->fk_bank_record_import) || !empty($obj->date_scraped) || !empty($obj->record_type_origin));
}

/**
 * Compute a normalized 0..100 label similarity percentage for line matching.
 *
 * @param  string $a First label
 * @param  string $b Second label
 * @return float
 */
function ezcomptaLabelSimilarityScore($a, $b)
{
	$normA = (string) preg_replace('/[^a-z0-9]+/', ' ', dol_strtolower(dol_string_unaccent((string) $a)));
	$normB = (string) preg_replace('/[^a-z0-9]+/', ' ', dol_strtolower(dol_string_unaccent((string) $b)));
	$normA = trim($normA);
	$normB = trim($normB);
	if ($normA === '' || $normB === '') {
		return 0.0;
	}
	if ($normA === $normB || strpos($normA, $normB) !== false || strpos($normB, $normA) !== false) {
		return 100.0;
	}
	$pct = 0.0;
	similar_text($normA, $normB, $pct);
	return (float) $pct;
}

/**
 * Format Dolibarr invoice/supplier invoice status info cleanly.
 *
 * @param  int       $fk_statut Invoice fk_statut
 * @param  int       $paye      Paid flag
 * @param  Translate $langs     Translate object
 * @return array{label:string,css:string}
 */
function ezcomptaGetInvoicePieceStatusInfo($fk_statut, $paye, Translate $langs)
{
	if ((int) $paye === 1 || (int) $fk_statut === 2) {
		return array('label' => $langs->trans("PieceStatusPaid"), 'css' => 'badge-status4');
	}
	if ((int) $fk_statut === 3) {
		return array('label' => $langs->trans("PieceStatusAbandoned"), 'css' => 'badge-status5');
	}
	if ((int) $fk_statut === 1) {
		return array('label' => $langs->trans("PieceStatusUnpaid"), 'css' => 'badge-warning');
	}
	return array('label' => $langs->trans("PieceStatusDraft"), 'css' => 'badge-status1');
}

/**
 * Build rich HTML hover tooltip for an accounting piece (thirdparty, contacts, dates, amounts, remaining to pay).
 *
 * @param  array<string,mixed> $info  Piece metadata map
 * @param  Translate           $langs Translate object
 * @return string                     HTML tooltip content for dolPrintHTMLForAttribute()
 */
function ezcomptaFormatPieceHoverTooltip(array $info, Translate $langs)
{
	$langs->loadLangs(array('main', 'bills', 'companies', 'other'));
	$lines = array();
	$title = !empty($info['title']) ? $info['title'] : $langs->trans("PieceStatus");
	$lines[] = '<u><b>'.dol_escape_htmltag((string) $title).'</b></u>'.(!empty($info['status_label']) ? ' <span class="badge '.dol_escape_htmltag((string) $info['status_css']).' font-small">'.dol_escape_htmltag((string) $info['status_label']).'</span>' : '');

	if (!empty($info['ref'])) {
		$lines[] = '<b>'.$langs->trans("Ref").':</b> '.dol_escape_htmltag((string) $info['ref']);
	}
	if (!empty($info['ext_ref'])) {
		$lines[] = '<b>'.$langs->trans(!empty($info['ext_ref_label']) ? $info['ext_ref_label'] : 'Ref').':</b> '.dol_escape_htmltag((string) $info['ext_ref']);
	}
	if (!empty($info['label'])) {
		$lines[] = '<b>'.$langs->trans("Label").':</b> '.dol_escape_htmltag((string) $info['label']);
	}
	if (!empty($info['soc_name'])) {
		$socStr = dol_escape_htmltag((string) $info['soc_name']);
		$socExtras = array();
		if (!empty($info['soc_phone'])) {
			$socExtras[] = dol_escape_htmltag((string) $info['soc_phone']);
		}
		if (!empty($info['soc_email'])) {
			$socExtras[] = dol_escape_htmltag((string) $info['soc_email']);
		}
		if (!empty($socExtras)) {
			$socStr .= ' ('.implode(' &bull; ', $socExtras).')';
		}
		$lines[] = '<b>'.$langs->trans("ThirdParty").':</b> '.$socStr;
	}
	if (!empty($info['contacts'])) {
		$contactLines = array();
		foreach ($info['contacts'] as $c) {
			$cTxt = dol_escape_htmltag((string) $c['name']);
			if (!empty($c['role'])) {
				$cTxt .= ' ['.dol_escape_htmltag((string) $c['role']).']';
			}
			$cExtra = array();
			if (!empty($c['phone'])) {
				$cExtra[] = dol_escape_htmltag((string) $c['phone']);
			}
			if (!empty($c['email'])) {
				$cExtra[] = dol_escape_htmltag((string) $c['email']);
			}
			if (!empty($cExtra)) {
				$cTxt .= ' - '.implode(' / ', $cExtra);
			}
			$contactLines[] = $cTxt;
		}
		$lines[] = '<b>'.$langs->trans("Contacts").':</b> '.implode('<br>&nbsp;&nbsp;&bull; ', $contactLines);
	}
	if (!empty($info['datef'])) {
		$dateStr = dol_print_date((int) $info['datef'], 'day');
		if (!empty($info['date_due'])) {
			$dateStr .= ' | <b>'.$langs->trans("DateDue").':</b> '.dol_print_date((int) $info['date_due'], 'day');
		}
		$lines[] = '<b>'.$langs->trans("Date").':</b> '.$dateStr;
	}
	if (!empty($info['pay_date'])) {
		$payStr = dol_print_date((int) $info['pay_date'], 'day');
		if (!empty($info['pay_num'])) {
			$payStr .= ' ('.dol_escape_htmltag((string) $info['pay_num']).')';
		}
		$lines[] = '<b>'.$langs->trans("DatePayment").':</b> '.$payStr;
	}
	if (isset($info['total_ttc']) && $info['total_ttc'] !== null) {
		$amtStr = '';
		if (isset($info['total_ht']) && $info['total_ht'] !== null) {
			$amtStr .= 'HT: '.price((float) $info['total_ht'], 0, $langs, 1, -1, 2).' | ';
		}
		if (isset($info['total_tva']) && $info['total_tva'] !== null && abs((float) $info['total_tva']) >= 0.001) {
			$amtStr .= 'TVA: '.price((float) $info['total_tva'], 0, $langs, 1, -1, 2).' | ';
		}
		$amtStr .= '<b>TTC: '.price((float) $info['total_ttc'], 0, $langs, 1, -1, 2).'</b>';
		$lines[] = '<b>'.$langs->trans("Amount").':</b> '.$amtStr;
	}
	if (isset($info['payment_line_amount']) && $info['payment_line_amount'] !== null) {
		$lines[] = '<b>'.$langs->trans("ThisPaymentAmount").':</b> '.price((float) $info['payment_line_amount'], 0, $langs, 1, -1, 2);
	}
	if (isset($info['total_paid']) && $info['total_paid'] !== null && isset($info['remain_to_pay']) && $info['remain_to_pay'] !== null) {
		$lines[] = '<b>'.$langs->trans("AlreadyPaid").':</b> '.price((float) $info['total_paid'], 0, $langs, 1, -1, 2).' | <b>'.$langs->trans("RemainderToPay").':</b> '.price((float) $info['remain_to_pay'], 0, $langs, 1, -1, 2);
	}
	if (!empty($info['note_public'])) {
		$cleanNote = trim(preg_replace('/\s+/', ' ', strip_tags((string) $info['note_public'])));
		if ($cleanNote !== '') {
			$lines[] = '<b>'.$langs->trans("NotePublic").':</b> '.dol_escape_htmltag(dol_trunc($cleanNote, 120));
		}
	}

	return implode('<br>', $lines);
}

/**
 * Batch-load linked accounting documents (invoices, supplier invoices, various payments, companies, contacts)
 * for a list of llx_bank rowids without N+1 queries.
 *
 * @param  DoliDB           $db      Database handler
 * @param  array<int>       $bankIds List of llx_bank rowids
 * @param  Translate        $langs   Translate object
 * @return array<int,array<string,mixed>> Indexed by fk_bank
 */
function ezcomptaLoadBatchLinkedDocuments(DoliDB $db, array $bankIds, Translate $langs)
{
	$result = array();
	$bankIds = array_values(array_unique(array_filter(array_map('intval', $bankIds), function ($v) {
		return $v > 0;
	})));
	if (empty($bankIds)) {
		return $result;
	}

	$payIds = array();
	$paySuppIds = array();
	$payVarIds = array();
	$urlsByBank = array();

	$sqlUrl = "SELECT bu.fk_bank, bu.url_id, bu.url, bu.label, bu.type";
	$sqlUrl .= " FROM ".MAIN_DB_PREFIX."bank_url as bu";
	$sqlUrl .= " WHERE bu.fk_bank IN (".$db->sanitize(implode(',', $bankIds)).")";
	$resUrl = $db->query($sqlUrl);
	if ($resUrl) {
		while ($obj = $db->fetch_object($resUrl)) {
			$bid = (int) $obj->fk_bank;
			if (!isset($urlsByBank[$bid])) {
				$urlsByBank[$bid] = array();
			}
			$urlsByBank[$bid][] = $obj;
			if ($obj->type === 'payment' && (int) $obj->url_id > 0) {
				$payIds[(int) $obj->url_id] = (int) $obj->url_id;
			} elseif ($obj->type === 'payment_supplier' && (int) $obj->url_id > 0) {
				$paySuppIds[(int) $obj->url_id] = (int) $obj->url_id;
			} elseif ($obj->type === 'payment_various' && (int) $obj->url_id > 0) {
				$payVarIds[(int) $obj->url_id] = (int) $obj->url_id;
			}
		}
		$db->free($resUrl);
	}

	$custFacIds = array();
	$suppFacIds = array();
	$socIds = array();

	// Customer invoices attached to payments
	$custInvByPay = array();
	if (!empty($payIds)) {
		$sqlPf = "SELECT pf.fk_paiement, pf.amount as payment_line_amount, p.datep as pay_date, p.num_paiement as pay_num, ";
		$sqlPf .= "f.rowid as facid, f.ref, f.ref_client, f.datef, f.date_lim_reglement, f.total_ht, f.total_tva, f.total_ttc, f.fk_statut, f.paye, f.note_public, f.fk_soc, ";
		$sqlPf .= "s.nom as soc_name, s.phone as soc_phone, s.email as soc_email, ";
		$sqlPf .= "COALESCE((SELECT SUM(pf2.amount) FROM ".MAIN_DB_PREFIX."paiement_facture as pf2 WHERE pf2.fk_facture = f.rowid), 0) as total_paid ";
		$sqlPf .= "FROM ".MAIN_DB_PREFIX."paiement_facture as pf ";
		$sqlPf .= "INNER JOIN ".MAIN_DB_PREFIX."facture as f ON f.rowid = pf.fk_facture ";
		$sqlPf .= "LEFT JOIN ".MAIN_DB_PREFIX."paiement as p ON p.rowid = pf.fk_paiement ";
		$sqlPf .= "LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON s.rowid = f.fk_soc ";
		$sqlPf .= "WHERE pf.fk_paiement IN (".$db->sanitize(implode(',', array_values($payIds))).")";
		$resPf = $db->query($sqlPf);
		if ($resPf) {
			while ($obj = $db->fetch_object($resPf)) {
				$custInvByPay[(int) $obj->fk_paiement][] = $obj;
				$custFacIds[(int) $obj->facid] = (int) $obj->facid;
				if (!empty($obj->fk_soc)) {
					$socIds[(int) $obj->fk_soc] = (int) $obj->fk_soc;
				}
			}
			$db->free($resPf);
		}
	}

	// Supplier invoices attached to supplier payments
	$suppInvByPay = array();
	if (!empty($paySuppIds)) {
		$sqlPff = "SELECT pff.fk_paiementfourn, pff.amount as payment_line_amount, pf2.datep as pay_date, pf2.num_paiement as pay_num, ";
		$sqlPff .= "ff.rowid as facid, ff.ref, ff.ref_supplier, ff.libelle, ff.datef, ff.date_lim_reglement, ff.total_ht, ff.total_tva, ff.total_ttc, ff.fk_statut, ff.paye, ff.note_public, ff.fk_soc, ";
		$sqlPff .= "s.nom as soc_name, s.phone as soc_phone, s.email as soc_email, ";
		$sqlPff .= "COALESCE((SELECT SUM(pff2.amount) FROM ".MAIN_DB_PREFIX."paiementfourn_facturefourn as pff2 WHERE pff2.fk_facturefourn = ff.rowid), 0) as total_paid ";
		$sqlPff .= "FROM ".MAIN_DB_PREFIX."paiementfourn_facturefourn as pff ";
		$sqlPff .= "INNER JOIN ".MAIN_DB_PREFIX."facture_fourn as ff ON ff.rowid = pff.fk_facturefourn ";
		$sqlPff .= "LEFT JOIN ".MAIN_DB_PREFIX."paiementfourn as pf2 ON pf2.rowid = pff.fk_paiementfourn ";
		$sqlPff .= "LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON s.rowid = ff.fk_soc ";
		$sqlPff .= "WHERE pff.fk_paiementfourn IN (".$db->sanitize(implode(',', array_values($paySuppIds))).")";
		$resPff = $db->query($sqlPff);
		if ($resPff) {
			while ($obj = $db->fetch_object($resPff)) {
				$suppInvByPay[(int) $obj->fk_paiementfourn][] = $obj;
				$suppFacIds[(int) $obj->facid] = (int) $obj->facid;
				if (!empty($obj->fk_soc)) {
					$socIds[(int) $obj->fk_soc] = (int) $obj->fk_soc;
				}
			}
			$db->free($resPff);
		}
	}

	// Various payments
	$varById = array();
	if (!empty($payVarIds)) {
		$sqlPv = "SELECT rowid, ref, label, datep, amount FROM ".MAIN_DB_PREFIX."payment_various WHERE rowid IN (".$db->sanitize(implode(',', array_values($payVarIds))).")";
		$resPv = $db->query($sqlPv);
		if ($resPv) {
			while ($obj = $db->fetch_object($resPv)) {
				$varById[(int) $obj->rowid] = $obj;
			}
			$db->free($resPv);
		}
	}

	// Batch load contacts linked directly to invoices (llx_element_contact) and fallback thirdparty contacts (llx_socpeople)
	$contactsByElement = array();
	if (!empty($custFacIds) || !empty($suppFacIds)) {
		$ecConds = array();
		if (!empty($custFacIds)) {
			$ecConds[] = "(ctc.element = 'facture' AND ec.element_id IN (".$db->sanitize(implode(',', array_values($custFacIds)))."))";
		}
		if (!empty($suppFacIds)) {
			$ecConds[] = "(ctc.element = 'invoice_supplier' AND ec.element_id IN (".$db->sanitize(implode(',', array_values($suppFacIds)))."))";
		}
		$sqlEc = "SELECT ec.element_id, ctc.element, ctc.libelle as role_label, sp.firstname, sp.lastname, sp.email, COALESCE(NULLIF(sp.phone,''), NULLIF(sp.phone_mobile,''), sp.phone_perso) as phone ";
		$sqlEc .= "FROM ".MAIN_DB_PREFIX."element_contact as ec ";
		$sqlEc .= "INNER JOIN ".MAIN_DB_PREFIX."c_type_contact as ctc ON ctc.rowid = ec.fk_c_type_contact ";
		$sqlEc .= "INNER JOIN ".MAIN_DB_PREFIX."socpeople as sp ON sp.rowid = ec.fk_socpeople ";
		$sqlEc .= "WHERE ".implode(' OR ', $ecConds);
		$resEc = $db->query($sqlEc);
		if ($resEc) {
			while ($cobj = $db->fetch_object($resEc)) {
				$ek = $cobj->element.'_'.((int) $cobj->element_id);
				$contactsByElement[$ek][] = array(
					'name' => trim($cobj->firstname.' '.$cobj->lastname),
					'role' => (string) $cobj->role_label,
					'phone' => (string) $cobj->phone,
					'email' => (string) $cobj->email,
				);
			}
			$db->free($resEc);
		}
	}
	$contactsBySoc = array();
	if (!empty($socIds)) {
		$sqlSp = "SELECT fk_soc, firstname, lastname, email, COALESCE(NULLIF(phone,''), NULLIF(phone_mobile,''), phone_perso) as phone ";
		$sqlSp .= "FROM ".MAIN_DB_PREFIX."socpeople ";
		$sqlSp .= "WHERE fk_soc IN (".$db->sanitize(implode(',', array_values($socIds))).") AND statut = 1 ";
		$sqlSp .= "ORDER BY rowid ASC";
		$resSp = $db->query($sqlSp);
		if ($resSp) {
			while ($sp = $db->fetch_object($resSp)) {
				$sid = (int) $sp->fk_soc;
				if (!isset($contactsBySoc[$sid])) {
					$contactsBySoc[$sid] = array();
				}
				if (count($contactsBySoc[$sid]) < 3) {
					$contactsBySoc[$sid][] = array(
						'name' => trim($sp->firstname.' '.$sp->lastname),
						'role' => '',
						'phone' => (string) $sp->phone,
						'email' => (string) $sp->email,
					);
				}
			}
			$db->free($resSp);
		}
	}

	foreach ($urlsByBank as $bid => $urlObjs) {
		$entry = array('pieces' => array(), 'company_label' => '', 'company_id' => 0);
		$seenPiece = array();
		foreach ($urlObjs as $uobj) {
			if ($uobj->type === 'company') {
				$entry['company_label'] = (string) $uobj->label;
				$entry['company_id'] = (int) $uobj->url_id;
			} elseif ($uobj->type === 'payment' && !empty($custInvByPay[(int) $uobj->url_id])) {
				foreach ($custInvByPay[(int) $uobj->url_id] as $inv) {
					$k = 'facture_'.((int) $inv->facid);
					if (isset($seenPiece[$k])) {
						continue;
					}
					$seenPiece[$k] = true;
					$st = ezcomptaGetInvoicePieceStatusInfo((int) $inv->fk_statut, (int) $inv->paye, $langs);
					$totalPaid = (float) $inv->total_paid;
					$remain = ((int) $inv->paye === 1) ? 0.0 : max(0.0, round((float) $inv->total_ttc - $totalPaid, 2));
					$contacts = !empty($contactsByElement[$k]) ? $contactsByElement[$k] : (!empty($contactsBySoc[(int) $inv->fk_soc]) ? $contactsBySoc[(int) $inv->fk_soc] : array());
					$tip = ezcomptaFormatPieceHoverTooltip(array(
						'title' => $langs->trans("Invoice"),
						'ref' => (string) $inv->ref,
						'ext_ref' => !empty($inv->ref_client) ? (string) $inv->ref_client : '',
						'ext_ref_label' => 'RefCustomer',
						'status_label' => $st['label'],
						'status_css' => $st['css'],
						'soc_name' => (string) $inv->soc_name,
						'soc_phone' => (string) $inv->soc_phone,
						'soc_email' => (string) $inv->soc_email,
						'contacts' => $contacts,
						'datef' => !empty($inv->datef) ? $db->jdate($inv->datef) : 0,
						'date_due' => !empty($inv->date_lim_reglement) ? $db->jdate($inv->date_lim_reglement) : 0,
						'pay_date' => !empty($inv->pay_date) ? $db->jdate($inv->pay_date) : 0,
						'pay_num' => (string) $inv->pay_num,
						'total_ht' => (float) $inv->total_ht,
						'total_tva' => (float) $inv->total_tva,
						'total_ttc' => (float) $inv->total_ttc,
						'payment_line_amount' => (float) $inv->payment_line_amount,
						'total_paid' => $totalPaid,
						'remain_to_pay' => $remain,
						'note_public' => (string) $inv->note_public,
					), $langs);
					$entry['pieces'][] = array(
						'ref' => (string) $inv->ref,
						'url' => DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $inv->facid),
						'status_label' => $st['label'],
						'status_css' => $st['css'],
						'tooltip' => $tip,
					);
				}
			} elseif ($uobj->type === 'payment_supplier' && !empty($suppInvByPay[(int) $uobj->url_id])) {
				foreach ($suppInvByPay[(int) $uobj->url_id] as $inv) {
					$k = 'invoice_supplier_'.((int) $inv->facid);
					if (isset($seenPiece[$k])) {
						continue;
					}
					$seenPiece[$k] = true;
					$st = ezcomptaGetInvoicePieceStatusInfo((int) $inv->fk_statut, (int) $inv->paye, $langs);
					$totalPaid = (float) $inv->total_paid;
					$remain = ((int) $inv->paye === 1) ? 0.0 : max(0.0, round((float) $inv->total_ttc - $totalPaid, 2));
					$contacts = !empty($contactsByElement[$k]) ? $contactsByElement[$k] : (!empty($contactsBySoc[(int) $inv->fk_soc]) ? $contactsBySoc[(int) $inv->fk_soc] : array());
					$tip = ezcomptaFormatPieceHoverTooltip(array(
						'title' => $langs->trans("SupplierInvoice"),
						'ref' => (string) $inv->ref,
						'ext_ref' => !empty($inv->ref_supplier) ? (string) $inv->ref_supplier : '',
						'ext_ref_label' => 'RefSupplier',
						'label' => !empty($inv->libelle) ? (string) $inv->libelle : '',
						'status_label' => $st['label'],
						'status_css' => $st['css'],
						'soc_name' => (string) $inv->soc_name,
						'soc_phone' => (string) $inv->soc_phone,
						'soc_email' => (string) $inv->soc_email,
						'contacts' => $contacts,
						'datef' => !empty($inv->datef) ? $db->jdate($inv->datef) : 0,
						'date_due' => !empty($inv->date_lim_reglement) ? $db->jdate($inv->date_lim_reglement) : 0,
						'pay_date' => !empty($inv->pay_date) ? $db->jdate($inv->pay_date) : 0,
						'pay_num' => (string) $inv->pay_num,
						'total_ht' => (float) $inv->total_ht,
						'total_tva' => (float) $inv->total_tva,
						'total_ttc' => (float) $inv->total_ttc,
						'payment_line_amount' => (float) $inv->payment_line_amount,
						'total_paid' => $totalPaid,
						'remain_to_pay' => $remain,
						'note_public' => (string) $inv->note_public,
					), $langs);
					$entry['pieces'][] = array(
						'ref' => (string) $inv->ref,
						'url' => DOL_URL_ROOT.'/fourn/facture/card.php?facid='.((int) $inv->facid),
						'status_label' => $st['label'],
						'status_css' => $st['css'],
						'tooltip' => $tip,
					);
				}
			} elseif ($uobj->type === 'payment_various' && !empty($varById[(int) $uobj->url_id])) {
				$pv = $varById[(int) $uobj->url_id];
				$k = 'various_'.((int) $pv->rowid);
				if (!isset($seenPiece[$k])) {
					$seenPiece[$k] = true;
					$refPv = !empty($pv->ref) ? (string) $pv->ref : '#'.((int) $pv->rowid);
					$tip = ezcomptaFormatPieceHoverTooltip(array(
						'title' => $langs->trans("VariousPayment"),
						'ref' => $refPv,
						'label' => (string) $pv->label,
						'status_label' => $langs->trans("PieceStatusValidated"),
						'status_css' => 'badge-status4',
						'datef' => !empty($pv->datep) ? $db->jdate($pv->datep) : 0,
						'total_ttc' => (float) $pv->amount,
					), $langs);
					$entry['pieces'][] = array(
						'ref' => $refPv,
						'url' => DOL_URL_ROOT.'/compta/bank/various_payment/card.php?id='.((int) $pv->rowid),
						'status_label' => $langs->trans("PieceStatusValidated"),
						'status_css' => 'badge-status4',
						'tooltip' => $tip,
					);
				}
			}
		}
		if (empty($entry['pieces'])) {
			foreach ($urlObjs as $uobj) {
				if ($uobj->type !== 'company' && !empty($uobj->url) && (int) $uobj->url_id > 0) {
					$refGen = !empty($uobj->label) ? (string) $uobj->label : $uobj->type.' #'.((int) $uobj->url_id);
					$entry['pieces'][] = array(
						'ref' => $refGen,
						'url' => DOL_URL_ROOT.$uobj->url.((int) $uobj->url_id),
						'status_label' => $langs->trans("PieceStatusValidated"),
						'status_css' => 'badge-info',
						'tooltip' => dol_escape_htmltag($refGen),
					);
					break;
				}
			}
		}
		$result[$bid] = $entry;
	}

	return $result;
}

/**
 * Compute confidence score (0..100), rule identifier, level and explanation for a statement/import pair.
 *
 * @param  stdClass  $srow  Locked statement line row
 * @param  stdClass  $imp   Matched imported line row
 * @param  Translate $langs Translate object
 * @return array{score:int,rule:string,level:string,reason:string}
 */
function ezcomptaComputeControlConfidence($srow, $imp, Translate $langs)
{
	if ((int) $imp->rowid === (int) $srow->rowid) {
		return array(
			'score' => 100,
			'rule' => 'direct',
			'level' => 'high',
			'reason' => $langs->transnoentities("MatchRuleDirectImport"),
		);
	}

	$impAmt = isset($imp->amt_imp) ? (float) $imp->amt_imp : (float) $srow->amt_stmt;
	$daysDiff = abs((int) round(($srow->bdate_ts - $imp->bdate_ts) / 86400));
	$amtSame = (abs((float) $srow->amt_stmt - $impAmt) < 0.001);
	$isoSame = ($srow->iso_ref !== '' && $imp->iso_ref !== '' && $srow->iso_ref === $imp->iso_ref);
	$lblScore = (int) round(ezcomptaLabelSimilarityScore($srow->label, $imp->label));
	$impRecOrig = isset($imp->record_type_origin) ? dol_strtoupper(trim((string) $imp->record_type_origin)) : '';

	if ($impRecOrig === 'FROM_STATEMENT' && $amtSame && $daysDiff === 0) {
		$score = 100;
		$rule = 'from_statement';
		$reason = $langs->transnoentities("MatchRuleFromStatement");
	} elseif ($isoSame && $amtSame) {
		$score = 100;
		$rule = 'iso_ref';
		$reason = $langs->transnoentities("MatchRuleIsoRef");
	} elseif ($daysDiff === 0 && $amtSame) {
		$score = (int) min(99, 90 + (int) round($lblScore * 0.09));
		$rule = 'exact_date_amt';
		$reason = $langs->transnoentities("MatchRuleExactDateAmt", (string) $lblScore);
	} elseif ($amtSame) {
		$score = (int) max(68, min(89, 85 - ($daysDiff * 5) + (int) round($lblScore * 0.09)));
		$rule = 'near_date_amt';
		$reason = $langs->transnoentities("MatchRuleNearDateAmt", (string) $daysDiff, (string) $lblScore);
	} else {
		$score = (int) max(20, min(64, (int) round($lblScore * 0.65) - ($daysDiff * 5)));
		$rule = 'label_diff';
		$reason = $langs->transnoentities("MatchRuleLabelDiff", (string) $daysDiff, (string) $lblScore);
	}

	$level = ($score >= 90) ? 'high' : (($score >= 70) ? 'medium' : 'low');

	return array(
		'score' => $score,
		'rule' => $rule,
		'level' => $level,
		'reason' => $reason,
	);
}

/**
 * Persist manual equality validations using Dolibarr standard llx_element_element table.
 *
 * @param  DoliDB                              $db    Database handler
 * @param  User                                $user  Validating user (unused in element_element schema, kept for signature consistency)
 * @param  array<int,array<string,int|string>> $items List of validated statement/import pairs
 * @return int                                       Number of saved links, or -1 on error
 */
function ezcomptaSaveControlEqualityValidation(DoliDB $db, User $user, array $items)
{
	if (empty($items)) {
		return 0;
	}

	$db->begin();
	$saved = 0;

	foreach ($items as $it) {
		$stmtId = (int) $it['stmt_id'];
		$impId = (int) $it['imp_id'];
		if ($stmtId <= 0 || $impId <= 0) {
			continue;
		}
		$sqlDel = "DELETE FROM ".MAIN_DB_PREFIX."element_element ";
		$sqlDel .= "WHERE fk_source = ".$stmtId." ";
		$sqlDel .= "AND sourcetype = 'bank_import' ";
		$sqlDel .= "AND targettype = 'bank_import' ";
		$sqlDel .= "AND relationtype = 'control_equal'";
		if (!$db->query($sqlDel)) {
			$db->rollback();
			return -1;
		}

		$sqlIns = "INSERT INTO ".MAIN_DB_PREFIX."element_element (fk_source, sourcetype, fk_target, targettype, relationtype) VALUES (";
		$sqlIns .= $stmtId.", 'bank_import', ".$impId.", 'bank_import', 'control_equal')";
		if (!$db->query($sqlIns)) {
			$db->rollback();
			return -1;
		}
		$saved++;
	}

	$db->commit();
	return $saved;
}

/**
 * Remove manual equality validations from Dolibarr standard llx_element_element table.
 *
 * @param  DoliDB     $db      Database handler
 * @param  array<int> $stmtIds Statement line IDs
 * @return int                 Affected rows or -1 on error
 */
function ezcomptaRemoveControlEqualityValidation(DoliDB $db, array $stmtIds)
{
	$stmtIds = array_values(array_unique(array_filter(array_map('intval', $stmtIds), function ($v) {
		return $v > 0;
	})));
	if (empty($stmtIds)) {
		return 0;
	}

	$sql = "DELETE FROM ".MAIN_DB_PREFIX."element_element ";
	$sql .= "WHERE sourcetype = 'bank_import' ";
	$sql .= "AND targettype = 'bank_import' ";
	$sql .= "AND relationtype = 'control_equal' ";
	$sql .= "AND fk_source IN (".$db->sanitize(implode(',', $stmtIds)).")";
	$resql = $db->query($sql);
	return $resql ? (int) $db->affected_rows($resql) : -1;
}

/**
 * Create standalone imported lines in llx_bank_import copied from locked statement lines
 * and link each created import line to its statement line in llx_element_element (100% confidence).
 *
 * @param  DoliDB     $db      Database handler
 * @param  User       $user    User creating the import lines
 * @param  array<int> $stmtIds Locked statement line rowids (in llx_bank_import)
 * @return int                 Number of created import lines, or -1 on error
 */
function ezcomptaCreateImportsFromLockedStatements(DoliDB $db, User $user, array $stmtIds)
{
	require_once DOL_DOCUMENT_ROOT.'/custom/ezcompta/class/bankrecord.class.php';
	require_once DOL_DOCUMENT_ROOT.'/custom/ezcompta/class/bankrecordline.class.php';

	$stmtIds = array_values(array_unique(array_filter(array_map('intval', $stmtIds), function ($v) {
		return $v > 0;
	})));
	if (empty($stmtIds)) {
		return 0;
	}

	$sql = "SELECT bi.* FROM ".MAIN_DB_PREFIX."bank_import as bi ";
	$sql .= "INNER JOIN ".MAIN_DB_PREFIX."bank_record as br ON br.rowid = bi.fk_bank_record_statement ";
	$sql .= "WHERE bi.rowid IN (".$db->sanitize(implode(',', $stmtIds)).") ";
	$sql .= "AND bi.deleted_date IS NULL ";
	$sql .= "AND br.status = ".((int) BankRecord::STATUS_LOCKED)." ";
	$sql .= "AND br.entity IN (".getEntity('bank_record').")";
	$resql = $db->query($sql);
	if (!$resql) {
		return -1;
	}

	$srcRows = array();
	while ($obj = $db->fetch_object($resql)) {
		$srcRows[] = $obj;
	}
	$db->free($resql);

	if (empty($srcRows)) {
		return 0;
	}

	$batchKey = dol_print_date(dol_now(), '%Y%m%d%H%M%S');
	$db->begin();
	$created = 0;
	$linksToSave = array();

	foreach ($srcRows as $src) {
		$srcLine = new BankRecordLine($db);
		$srcLine->hydrateFromObject($src);

		$impLine = new BankRecordLine($db);
		$impLine->fk_bank_record_import = null;
		$impLine->fk_bank_record_statement = null;
		$impLine->id_account = (int) $srcLine->id_account;
		$impLine->fitid = $srcLine->fitid;
		$impLine->record_type = ($srcLine->amount < 0) ? 'DEBIT' : 'CREDIT';
		$impLine->record_type_origin = 'FROM_STATEMENT';
		$impLine->label = $srcLine->label;
		$impLine->label_origin = !empty($srcLine->label_origin) ? $srcLine->label_origin : $srcLine->label;
		$impLine->comment = $srcLine->comment;
		$impLine->note = $srcLine->note;
		$impLine->end_to_end_id = $srcLine->end_to_end_id;
		$impLine->acct_svcr_ref = $srcLine->acct_svcr_ref;
		$impLine->mandate_id = $srcLine->mandate_id;
		$impLine->check_number = $srcLine->check_number;
		$impLine->counterparty_name = $srcLine->counterparty_name;
		$impLine->counterparty_iban = $srcLine->counterparty_iban;
		$impLine->counterparty_bic = $srcLine->counterparty_bic;
		$impLine->remittance_structured = $srcLine->remittance_structured;
		$impLine->bank_tx_code = $srcLine->bank_tx_code;
		$impLine->proprietary_code = $srcLine->proprietary_code;
		$impLine->bdate = $srcLine->bdate;
		$impLine->vdate = $srcLine->vdate;
		$impLine->original_amount = ($srcLine->original_amount !== null) ? $srcLine->original_amount : $srcLine->amount;
		$impLine->original_currency = !empty($srcLine->original_currency) ? $srcLine->original_currency : 'EUR';
		$impLine->amount_debit = abs((float) $srcLine->amount_debit);
		$impLine->amount_credit = abs((float) $srcLine->amount_credit);
		$impLine->amount = $srcLine->amount;
		$impLine->charges_amount = $srcLine->charges_amount;
		$impLine->fk_soc = $srcLine->fk_soc;
		$impLine->fk_bank = $srcLine->fk_bank;
		$impLine->status = BankRecordLine::STATUS_IMPORTED;
		$impLine->import_key = $batchKey;

		$newId = $impLine->create($user, 1);
		if ($newId <= 0) {
			$db->rollback();
			return -1;
		}
		$linksToSave[] = array(
			'stmt_id' => (int) $src->rowid,
			'imp_id' => (int) $newId,
			'score' => 100,
			'rule' => 'from_statement',
		);
		$created++;
	}

	if (!empty($linksToSave)) {
		$resLink = ezcomptaSaveControlEqualityValidation($db, $user, $linksToSave);
		if ($resLink < 0) {
			$db->rollback();
			return -1;
		}
	}

	$db->commit();
	return $created;
}

/**
 * Build control rows starting from locked bank statements (llx_bank_record.status = 3),
 * matching 1-to-1 against imported lines (llx_bank_import) and Dolibarr bank entries (llx_bank).
 *
 * @param  DoliDB              $db      Database handler
 * @param  Translate           $langs   Translate object
 * @param  array<string,mixed> $filters Optional pre-query filters
 * @return array{rows:array<int,stdClass>,summary:array<string,int|float>}
 */
function ezcomptaBuildLockedControlRows(DoliDB $db, Translate $langs, array $filters = array())
{
	require_once DOL_DOCUMENT_ROOT.'/custom/ezcompta/class/bankrecord.class.php';

	$sql = "SELECT bi.rowid, bi.id_account, bi.fk_bank_record_statement, bi.fk_bank_record_import, bi.fitid, bi.end_to_end_id, bi.acct_svcr_ref, bi.check_number, ";
	$sql .= "bi.record_type, bi.record_type_origin, bi.bank_tx_code, bi.label, bi.note, bi.counterparty_name, bi.bdate, bi.vdate, bi.date_scraped, ";
	$sql .= "bi.amount_debit, bi.amount_credit, bi.original_amount, bi.fk_bank, bi.status, bi.import_key, bi.datas, ";
	$sql .= "br.ref as stmt_ref, br.ref_ext as stmt_ref_ext, br.dt_from as stmt_dt_from, br.dt_to as stmt_dt_to ";
	$sql .= "FROM ".MAIN_DB_PREFIX."bank_import as bi ";
	$sql .= "INNER JOIN ".MAIN_DB_PREFIX."bank_record as br ON br.rowid = bi.fk_bank_record_statement ";
	$sql .= "WHERE bi.deleted_date IS NULL ";
	$sql .= "AND br.status = ".((int) BankRecord::STATUS_LOCKED)." ";
	$sql .= "AND br.entity IN (".getEntity('bank_record').") ";

	if (!empty($filters['search_account']) && (int) $filters['search_account'] > 0) {
		$sql .= "AND bi.id_account = ".((int) $filters['search_account'])." ";
	}
	if (!empty($filters['search_stmt_ref'])) {
		$sql .= natural_search('br.ref', (string) $filters['search_stmt_ref']);
	}
	if (!empty($filters['search_date_start'])) {
		$sql .= "AND bi.bdate >= '".dol_print_date((int) $filters['search_date_start'], '%Y-%m-%d')."' ";
	}
	if (!empty($filters['search_date_end'])) {
		$sql .= "AND bi.bdate <= '".dol_print_date((int) $filters['search_date_end'], '%Y-%m-%d')."' ";
	}
	$sql .= "ORDER BY bi.bdate DESC, bi.rowid DESC";

	$stmtRows = array();
	$stmtIds = array();
	$accountIds = array();
	$explicitBankIds = array();
	$minTs = null;
	$maxTs = null;

	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$obj->bdate_ts = !empty($obj->bdate) ? $db->jdate($obj->bdate) : 0;
			$obj->amt_stmt = ezcomptaSignedImportAmount($obj);
			$obj->iso_ref = ezcomptaLineIsoRef($obj);
			$obj->origin_info = ezcomptaGetBankLineOriginInfo($obj, $langs);
			$obj->is_self_import = ezcomptaIsImportedLineObject($obj);
			$stmtRows[] = $obj;
			$stmtIds[(int) $obj->rowid] = (int) $obj->rowid;

			$accountIds[(int) $obj->id_account] = (int) $obj->id_account;
			if (!empty($obj->fk_bank) && (int) $obj->fk_bank > 0) {
				$explicitBankIds[(int) $obj->fk_bank] = (int) $obj->fk_bank;
			}
			if ($obj->bdate_ts > 0) {
				if ($minTs === null || $obj->bdate_ts < $minTs) {
					$minTs = $obj->bdate_ts;
				}
				if ($maxTs === null || $obj->bdate_ts > $maxTs) {
					$maxTs = $obj->bdate_ts;
				}
			}
		}
		$db->free($resql);
	}

	// Batch load persisted manual equality validations from Dolibarr standard llx_element_element
	$manualCtrlByStmtId = array();
	$forcedImpIds = array();
	if (!empty($stmtIds)) {
		$sqlCtrl = "SELECT ee.fk_source as fk_statement_line, ee.fk_target as fk_import_line, ee.relationtype ";
		$sqlCtrl .= "FROM ".MAIN_DB_PREFIX."element_element as ee ";
		$sqlCtrl .= "WHERE ee.sourcetype = 'bank_import' ";
		$sqlCtrl .= "AND ee.targettype = 'bank_import' ";
		$sqlCtrl .= "AND ee.relationtype = 'control_equal' ";
		$sqlCtrl .= "AND ee.fk_source IN (".$db->sanitize(implode(',', array_values($stmtIds))).")";
		$resCtrl = $db->query($sqlCtrl);
		if ($resCtrl) {
			while ($cobj = $db->fetch_object($resCtrl)) {
				$cobj->status = 1;
				$manualCtrlByStmtId[(int) $cobj->fk_statement_line] = $cobj;
				if (!empty($cobj->fk_import_line) && (int) $cobj->fk_import_line > 0) {
					$forcedImpIds[(int) $cobj->fk_import_line] = (int) $cobj->fk_import_line;
				}
			}
			$db->free($resCtrl);
		}
	}

	// Batch load candidate imported lines from llx_bank_import
	$impCandidates = array();
	if (!empty($stmtRows) && !empty($accountIds)) {
		$minDateSql = dol_print_date(($minTs ? $minTs - (7 * 86400) : dol_now()), '%Y-%m-%d');
		$maxDateSql = dol_print_date(($maxTs ? $maxTs + (7 * 86400) : dol_now()), '%Y-%m-%d');
		$sqlImp = "SELECT imp.rowid, imp.id_account, imp.fk_bank_record_statement, imp.fk_bank_record_import, imp.fitid, imp.end_to_end_id, imp.acct_svcr_ref, imp.check_number, ";
		$sqlImp .= "imp.record_type, imp.record_type_origin, imp.bank_tx_code, imp.label, imp.note, imp.counterparty_name, imp.bdate, imp.vdate, imp.date_scraped, ";
		$sqlImp .= "imp.amount_debit, imp.amount_credit, imp.original_amount, imp.fk_bank, imp.status, imp.import_key, imp.datas ";
		$sqlImp .= "FROM ".MAIN_DB_PREFIX."bank_import as imp ";
		$sqlImp .= "WHERE imp.deleted_date IS NULL ";
		$sqlImp .= "AND ((".ezcomptaGetImportedBankLineSqlCondition('imp')." ";
		$sqlImp .= "AND imp.id_account IN (".$db->sanitize(implode(',', array_values($accountIds))).") ";
		$sqlImp .= "AND imp.bdate >= '".$db->escape($minDateSql)."' AND imp.bdate <= '".$db->escape($maxDateSql)."')";
		if (!empty($forcedImpIds)) {
			$sqlImp .= " OR imp.rowid IN (".$db->sanitize(implode(',', array_values($forcedImpIds))).")";
		}
		$sqlImp .= ") ORDER BY imp.bdate ASC, imp.rowid ASC";
		$resImp = $db->query($sqlImp);
		if ($resImp) {
			while ($imp = $db->fetch_object($resImp)) {
				$imp->bdate_ts = !empty($imp->bdate) ? $db->jdate($imp->bdate) : 0;
				$imp->amt_imp = ezcomptaSignedImportAmount($imp);
				$imp->iso_ref = ezcomptaLineIsoRef($imp);
				$imp->origin_info = ezcomptaGetBankLineOriginInfo($imp, $langs);
				$impCandidates[(int) $imp->rowid] = $imp;
				if (!empty($imp->fk_bank) && (int) $imp->fk_bank > 0) {
					$explicitBankIds[(int) $imp->fk_bank] = (int) $imp->fk_bank;
				}
			}
			$db->free($resImp);
		}
	}

	// Pass-based 1-to-1 greedy matching: locked statement lines -> imported lines
	$usedImpIds = array();
	$matchedImpByStmtRow = array();

	// Priority 0a: Persisted manual validations lock in their exact fk_import_line first
	foreach ($stmtRows as $idx => $srow) {
		$sid = (int) $srow->rowid;
		if (!empty($manualCtrlByStmtId[$sid]) && (int) $manualCtrlByStmtId[$sid]->status === 1) {
			$fid = (int) $manualCtrlByStmtId[$sid]->fk_import_line;
			if ($fid === $sid) {
				$matchedImpByStmtRow[$idx] = $srow;
				$usedImpIds[$sid] = true;
			} elseif ($fid > 0 && isset($impCandidates[$fid]) && !isset($usedImpIds[$fid])) {
				$matchedImpByStmtRow[$idx] = $impCandidates[$fid];
				$usedImpIds[$fid] = true;
			}
		}
	}

	// Priority 0b: Mark lines that are already the imported record directly attached to the statement
	foreach ($stmtRows as $idx => $srow) {
		if (isset($matchedImpByStmtRow[$idx])) {
			continue;
		}
		if ($srow->is_self_import && !isset($usedImpIds[(int) $srow->rowid])) {
			$matchedImpByStmtRow[$idx] = $srow;
			$usedImpIds[(int) $srow->rowid] = true;
		}
	}

	// Run 3 matching passes for manual statement lines against standalone imported lines
	for ($pass = 1; $pass <= 3; $pass++) {
		$pairs = array();
		foreach ($stmtRows as $idx => $srow) {
			if (isset($matchedImpByStmtRow[$idx])) {
				continue;
			}
			$sDate = dol_print_date($srow->bdate_ts, '%Y-%m-%d');
			foreach ($impCandidates as $impId => $imp) {
				if (isset($usedImpIds[$impId]) || (int) $imp->id_account !== (int) $srow->id_account) {
					continue;
				}
				if (!empty($imp->fk_bank_record_statement) && (int) $imp->fk_bank_record_statement !== (int) $srow->fk_bank_record_statement) {
					continue;
				}
				$daysDiff = abs((int) round(($srow->bdate_ts - $imp->bdate_ts) / 86400));
				$amtSame = (abs($srow->amt_stmt - $imp->amt_imp) < 0.001);
				$isoSame = ($srow->iso_ref !== '' && $imp->iso_ref !== '' && $srow->iso_ref === $imp->iso_ref);
				$lblScore = ezcomptaLabelSimilarityScore($srow->label, $imp->label);

				$ok = false;
				$score = 0.0;
				if ($pass === 1) {
					$sameDay = ($sDate === dol_print_date($imp->bdate_ts, '%Y-%m-%d'));
					if ($isoSame || ($sameDay && $amtSame)) {
						$ok = true;
						$score = ($isoSame ? 10000.0 : 0.0) + ($amtSame ? 2000.0 : 0.0) + $lblScore;
					}
				} elseif ($pass === 2) {
					if ($daysDiff <= 3 && $amtSame) {
						$ok = true;
						$score = ((10 - $daysDiff) * 500.0) + $lblScore;
					}
				} elseif ($pass === 3) {
					$sameSign = (($srow->amt_stmt >= 0 && $imp->amt_imp >= 0) || ($srow->amt_stmt < 0 && $imp->amt_imp < 0));
					if ($daysDiff <= 1 && $sameSign && $lblScore >= 45.0) {
						$ok = true;
						$score = ($lblScore * 10.0) - $daysDiff;
					}
				}
				if ($ok) {
					$pairs[] = array('idx' => $idx, 'imp_id' => $impId, 'score' => $score);
				}
			}
		}
		usort($pairs, function ($a, $b) {
			return $b['score'] <=> $a['score'];
		});
		foreach ($pairs as $p) {
			if (!isset($matchedImpByStmtRow[$p['idx']]) && !isset($usedImpIds[$p['imp_id']])) {
				$matchedImpByStmtRow[$p['idx']] = $impCandidates[$p['imp_id']];
				$usedImpIds[$p['imp_id']] = true;
			}
		}
	}

	// Batch load Dolibarr llx_bank entries
	$bankEntries = array();
	if (!empty($stmtRows) && !empty($accountIds)) {
		$minDateSql = dol_print_date(($minTs ? $minTs - (7 * 86400) : dol_now()), '%Y-%m-%d');
		$maxDateSql = dol_print_date(($maxTs ? $maxTs + (7 * 86400) : dol_now()), '%Y-%m-%d');
		$sqlBank = "SELECT b.rowid, b.fk_account, b.dateo, b.datev, b.label, b.amount, b.rappro, b.num_releve";
		$sqlBank .= " FROM ".MAIN_DB_PREFIX."bank as b";
		$sqlBank .= " WHERE (b.fk_account IN (".$db->sanitize(implode(',', array_values($accountIds))).")";
		$sqlBank .= " AND b.dateo >= '".$db->escape($minDateSql)."' AND b.dateo <= '".$db->escape($maxDateSql)."')";
		if (!empty($explicitBankIds)) {
			$sqlBank .= " OR b.rowid IN (".$db->sanitize(implode(',', array_values($explicitBankIds))).")";
		}
		$sqlBank .= " ORDER BY b.dateo ASC, b.rowid ASC";
		$resBank = $db->query($sqlBank);
		if ($resBank) {
			while ($b = $db->fetch_object($resBank)) {
				$b->dateo_ts = !empty($b->dateo) ? $db->jdate($b->dateo) : 0;
				$b->amount_num = (float) $b->amount;
				$bankEntries[(int) $b->rowid] = $b;
			}
			$db->free($resBank);
		}
	}

	// Preload linked company/document data for all candidate llx_bank rows so label matching can use company name
	$docsByBankId = ezcomptaLoadBatchLinkedDocuments($db, array_keys($bankEntries), $langs);

	// 1-to-1 greedy matching: locked statement lines -> Dolibarr llx_bank
	$usedBankIds = array();
	$matchedBankByStmtRow = array();
	foreach ($stmtRows as $idx => $srow) {
		$imp = isset($matchedImpByStmtRow[$idx]) ? $matchedImpByStmtRow[$idx] : null;
		$directBankId = !empty($srow->fk_bank) ? (int) $srow->fk_bank : (($imp && !empty($imp->fk_bank)) ? (int) $imp->fk_bank : 0);
		if ($directBankId > 0 && isset($bankEntries[$directBankId]) && !isset($usedBankIds[$directBankId])) {
			$matchedBankByStmtRow[$idx] = $bankEntries[$directBankId];
			$usedBankIds[$directBankId] = true;
		}
	}
	$bankPairs = array();
	foreach ($stmtRows as $idx => $srow) {
		if (isset($matchedBankByStmtRow[$idx])) {
			continue;
		}
		foreach ($bankEntries as $bid => $bobj) {
			if (isset($usedBankIds[$bid]) || (int) $bobj->fk_account !== (int) $srow->id_account) {
				continue;
			}
			if (abs($srow->amt_stmt - $bobj->amount_num) >= 0.001) {
				continue;
			}
			$daysDiff = abs((int) round(($srow->bdate_ts - $bobj->dateo_ts) / 86400));
			if ($daysDiff > 5) {
				continue;
			}
			$compScore = 0.0;
			if (!empty($docsByBankId[$bid]['company_label'])) {
				$compScore = ezcomptaLabelSimilarityScore($srow->label, $docsByBankId[$bid]['company_label']);
			}
			$lblScore = max(ezcomptaLabelSimilarityScore($srow->label, $bobj->label), $compScore);
			$score = ((10 - $daysDiff) * 500.0) + $lblScore;
			$bankPairs[] = array('idx' => $idx, 'bid' => $bid, 'score' => $score);
		}
	}
	usort($bankPairs, function ($a, $b) {
		return $b['score'] <=> $a['score'];
	});
	foreach ($bankPairs as $bp) {
		if (!isset($matchedBankByStmtRow[$bp['idx']]) && !isset($usedBankIds[$bp['bid']])) {
			$matchedBankByStmtRow[$bp['idx']] = $bankEntries[$bp['bid']];
			$usedBankIds[$bp['bid']] = true;
		}
	}

	// Build final unified rows and summary counters
	$summary = array(
		'total' => 0,
		'equal' => 0,
		'diff' => 0,
		'missing' => 0,
		'validated_manual' => 0,
		'reconciled' => 0,
		'bank_found' => 0,
		'unreconciled' => 0,
		'sum_stmt_credit' => 0.0,
		'sum_stmt_debit' => 0.0,
		'sum_imp_credit' => 0.0,
		'sum_imp_debit' => 0.0,
	);
	$rows = array();
	foreach ($stmtRows as $idx => $srow) {
		$imp = isset($matchedImpByStmtRow[$idx]) ? $matchedImpByStmtRow[$idx] : null;
		$bank = isset($matchedBankByStmtRow[$idx]) ? $matchedBankByStmtRow[$idx] : null;
		$docInfo = ($bank && isset($docsByBankId[(int) $bank->rowid])) ? $docsByBankId[(int) $bank->rowid] : null;
		$ctrlObj = isset($manualCtrlByStmtId[(int) $srow->rowid]) ? $manualCtrlByStmtId[(int) $srow->rowid] : null;

		$row = new stdClass();
		$row->rowid = (int) $srow->rowid;
		$row->fk_bank_record_statement = (int) $srow->fk_bank_record_statement;
		$row->stmt_ref = (string) $srow->stmt_ref;
		$row->stmt_ref_ext = (string) $srow->stmt_ref_ext;
		$row->id_account = (int) $srow->id_account;
		$row->bdate_ts = (int) $srow->bdate_ts;
		$row->label = (string) $srow->label;
		$row->origin_info = $srow->origin_info;
		$row->origin_badge_html = ezcomptaGetBankLineOriginBadgeHtml($srow, $langs);
		$row->iso_ref = $srow->iso_ref;
		$row->amt_stmt = (float) $srow->amt_stmt;

		if ($imp !== null) {
			$row->imp_id = (int) $imp->rowid;
			$row->imp_bdate_ts = (int) $imp->bdate_ts;
			$row->imp_label = (string) $imp->label;
			$row->imp_iso_ref = (string) $imp->iso_ref;
			$row->imp_origin_info = $imp->origin_info;
			$row->imp_origin_badge_html = ($imp->rowid !== $srow->rowid) ? ezcomptaGetBankLineOriginBadgeHtml($imp, $langs) : '';
			$row->amt_imp = ($srow->is_self_import || (int) $imp->rowid === (int) $srow->rowid || !isset($imp->amt_imp)) ? (float) $srow->amt_stmt : (float) $imp->amt_imp;
			$row->diff_amount = (float) round($row->amt_stmt - $row->amt_imp, 2);
			$row->match_status = (abs($row->diff_amount) < 0.001) ? 'equal' : 'diff';
			if ($row->iso_ref === '' && $row->imp_iso_ref !== '') {
				$row->iso_ref = $row->imp_iso_ref;
			}
			$confInfo = ezcomptaComputeControlConfidence($srow, $imp, $langs);
			$row->confidence_score = $confInfo['score'];
			$row->confidence_level = $confInfo['level'];
			$row->confidence_reason = $confInfo['reason'];
			$row->match_rule = $confInfo['rule'];
		} else {
			$row->imp_id = 0;
			$row->imp_bdate_ts = 0;
			$row->imp_label = '';
			$row->imp_iso_ref = '';
			$row->imp_origin_info = null;
			$row->imp_origin_badge_html = '';
			$row->amt_imp = null;
			$row->diff_amount = null;
			$row->match_status = 'missing';
			$row->confidence_score = 0;
			$row->confidence_level = 'low';
			$row->confidence_reason = $langs->transnoentities("EqualityMissingImport");
			$row->match_rule = '';
		}

		$row->control_validated = ($ctrlObj !== null && (int) $ctrlObj->status === 1 && $row->imp_id > 0);
		$row->control_date_valid = 0;
		$row->control_user_name = '';

		$row->bank_id = $bank ? (int) $bank->rowid : 0;
		$row->bank_rappro = $bank ? (int) $bank->rappro : 0;
		$row->bank_num_releve = $bank ? (string) $bank->num_releve : '';
		$row->pieces = ($docInfo && !empty($docInfo['pieces'])) ? $docInfo['pieces'] : array();
		$row->company_label = ($docInfo && !empty($docInfo['company_label'])) ? $docInfo['company_label'] : '';
		$row->company_id = ($docInfo && !empty($docInfo['company_id'])) ? (int) $docInfo['company_id'] : 0;

		if ($row->bank_id > 0 && $row->bank_rappro === 1) {
			$row->reconcil_status = 'reconciled';
		} elseif ($row->bank_id > 0) {
			$row->reconcil_status = 'linked';
		} else {
			$row->reconcil_status = 'unreconciled';
		}

		$summary['total']++;
		if ($row->amt_stmt >= 0) {
			$summary['sum_stmt_credit'] += $row->amt_stmt;
		} else {
			$summary['sum_stmt_debit'] += abs($row->amt_stmt);
		}
		if ($row->amt_imp !== null) {
			if ($row->amt_imp >= 0) {
				$summary['sum_imp_credit'] += $row->amt_imp;
			} else {
				$summary['sum_imp_debit'] += abs($row->amt_imp);
			}
		}
		if ($row->match_status === 'equal') {
			$summary['equal']++;
		} elseif ($row->match_status === 'diff') {
			$summary['diff']++;
		} else {
			$summary['missing']++;
		}
		if ($row->control_validated) {
			$summary['validated_manual']++;
		}
		if ($row->reconcil_status === 'reconciled') {
			$summary['reconciled']++;
		} elseif ($row->reconcil_status === 'linked') {
			$summary['bank_found']++;
		} else {
			$summary['unreconciled']++;
		}

		$rows[] = $row;
	}

	return array('rows' => $rows, 'summary' => $summary);
}
