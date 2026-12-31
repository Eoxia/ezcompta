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
 * \file        class/bankstatementimporter.class.php
 * \ingroup     ezcompta
 * \brief       Parser and importer for OFX (SGML/XML), ISO 20022 CAMT.053 and CSV bank statements
 *              into Dolibarr standard tables (llx_bank_import and llx_bank_record).
 */

require_once __DIR__.'/bankrecord.class.php';
require_once __DIR__.'/bankrecordline.class.php';

/**
 * Parser and importer for OFX, CAMT.053 and CSV files using Dolibarr standard tables only.
 */
class BankStatementImporter
{
	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * @var string Last error message
	 */
	public $error = '';

	/**
	 * @var string[] Error messages
	 */
	public $errors = array();

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Detect bank file format from raw content and optional original filename
	 *
	 * @param  string $content  Raw file content
	 * @param  string $filename Optional original filename (for extension hint)
	 * @return string           'OFX', 'CAMT053', 'CSV', or '' if unknown
	 */
	public function detectFormat($content, $filename = '')
	{
		$clean = $this->stripUtf8Bom($content);
		$head = substr($clean, 0, 8192);

		if (stripos($head, '<BkToCstmrStmt') !== false || stripos($head, 'camt.053') !== false || stripos($clean, '<BkToCstmrStmt') !== false) {
			return 'CAMT053';
		}
		if (stripos($head, 'OFXHEADER:') !== false || stripos($head, '<OFX>') !== false || stripos($clean, '<OFX>') !== false) {
			return 'OFX';
		}

		$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		if ($ext === 'csv') {
			return 'CSV';
		}
		// Fallback heuristic when filename extension is unavailable (e.g. staged .dat): non-XML multi-line delimited text
		$trimmedHead = ltrim($head);
		if ($trimmedHead !== '' && $trimmedHead[0] !== '<' && (strpos($head, "\n") !== false || strpos($head, "\r") !== false)) {
			if (strpos($head, ';') !== false || strpos($head, ',') !== false || strpos($head, "\t") !== false) {
				return 'CSV';
			}
		}

		return '';
	}

	/**
	 * Parse an OFX, CAMT.053 or CSV file from disk
	 *
	 * @param  string $filepath         Absolute path to file
	 * @param  string $originalFilename Optional original filename for format hint
	 * @return array<string,mixed>|null Parsed payload ('format', 'statements' => array) or null on error
	 */
	public function parseFile($filepath, $originalFilename = '')
	{
		$this->error = '';
		$this->errors = array();

		if (!is_file($filepath) || !is_readable($filepath)) {
			$this->error = 'ErrorFileNotFound';
			$this->errors[] = $this->error;
			return null;
		}

		$content = file_get_contents($filepath);
		if ($content === false || trim($content) === '') {
			$this->error = 'ErrorEmptyImportFile';
			$this->errors[] = $this->error;
			return null;
		}

		return $this->parseContent($content, $originalFilename !== '' ? $originalFilename : basename($filepath));
	}

	/**
	 * Parse raw OFX, CAMT.053 or CSV content
	 *
	 * @param  string $content          Raw file content
	 * @param  string $originalFilename Optional original filename for format hint
	 * @return array<string,mixed>|null Parsed payload or null on error
	 */
	public function parseContent($content, $originalFilename = '')
	{
		$this->error = '';
		$this->errors = array();

		$format = $this->detectFormat($content, $originalFilename);
		if ($format === 'CAMT053') {
			return $this->parseCamt053($content);
		}
		if ($format === 'OFX') {
			return $this->parseOfx($content);
		}
		if ($format === 'CSV') {
			return $this->parseCsv($content);
		}

		$this->error = 'ErrorUnsupportedBankFileFormat';
		$this->errors[] = $this->error;
		return null;
	}

	/**
	 * Strip UTF-8 BOM if present
	 *
	 * @param  string $content Raw content
	 * @return string          Content without BOM
	 */
	protected function stripUtf8Bom($content)
	{
		if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
			return substr($content, 3);
		}
		return $content;
	}

	/**
	 * Normalize text encoding to UTF-8
	 *
	 * @param  string $content Input string
	 * @param  string $charset Declared source charset (optional)
	 * @return string          UTF-8 string
	 */
	protected function toUtf8($content, $charset = '')
	{
		$charsetUpper = strtoupper(trim($charset));
		if ($charsetUpper === '1252' || $charsetUpper === 'CP1252' || $charsetUpper === 'WINDOWS-1252' || $charsetUpper === 'ISO-8859-1' || $charsetUpper === '8859-1') {
			if (function_exists('mb_convert_encoding')) {
				$converted = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
				if (is_string($converted)) {
					return $converted;
				}
			}
		}

		if (function_exists('mb_check_encoding') && !mb_check_encoding($content, 'UTF-8')) {
			if (function_exists('mb_convert_encoding')) {
				$converted = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
				if (is_string($converted)) {
					return $converted;
				}
			}
		}

		return $content;
	}

	/**
	 * Parse an OFX SGML v1 or XML v2 payload
	 *
	 * @param  string $content Raw OFX content
	 * @return array<string,mixed>|null Parsed result or null on error
	 */
	protected function parseOfx($content)
	{
		$content = $this->stripUtf8Bom($content);

		$ofxPos = stripos($content, '<OFX>');
		if ($ofxPos === false) {
			$this->error = 'ErrorInvalidOFXContent';
			$this->errors[] = $this->error;
			return null;
		}

		$headerPart = substr($content, 0, $ofxPos);
		$charset = '';
		if (preg_match('/CHARSET\s*:\s*([^\r\n]+)/i', $headerPart, $m)) {
			$charset = trim($m[1]);
		} elseif (preg_match('/ENCODING\s*:\s*([^\r\n]+)/i', $headerPart, $m)) {
			$enc = strtoupper(trim($m[1]));
			if ($enc === 'USASCII') {
				$charset = '1252';
			}
		}

		$body = $this->toUtf8(substr($content, $ofxPos), $charset);
		$endPos = strripos($body, '</OFX>');
		if ($endPos !== false) {
			$body = substr($body, 0, $endPos + 6);
		}

		$xmlString = $this->convertOfxSgmlToXml($body);

		$prevErrors = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$xml = simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NONET);
		if ($xml === false) {
			$errList = libxml_get_errors();
			libxml_clear_errors();
			libxml_use_internal_errors($prevErrors);
			$this->error = !empty($errList) ? trim($errList[0]->message) : 'ErrorInvalidOFXContent';
			$this->errors[] = $this->error;
			return null;
		}
		libxml_use_internal_errors($prevErrors);

		$statements = array();

		// Bank statements: BANKMSGSRSV1/STMTTRNRS/STMTRS
		if (isset($xml->BANKMSGSRSV1->STMTTRNRS)) {
			foreach ($xml->BANKMSGSRSV1->STMTTRNRS as $trnrs) {
				if (isset($trnrs->STMTRS)) {
					$statements[] = $this->extractOfxStatement($trnrs->STMTRS, false);
				}
			}
		}
		// Credit card statements: CREDITCARDMSGSRSV1/CCSTMTTRNRS/CCSTMTRS
		if (isset($xml->CREDITCARDMSGSRSV1->CCSTMTTRNRS)) {
			foreach ($xml->CREDITCARDMSGSRSV1->CCSTMTTRNRS as $trnrs) {
				if (isset($trnrs->CCSTMTRS)) {
					$statements[] = $this->extractOfxStatement($trnrs->CCSTMTRS, true);
				}
			}
		}

		if (empty($statements)) {
			$this->error = 'ErrorNoStatementFoundInFile';
			$this->errors[] = $this->error;
			return null;
		}

		return array(
			'format'     => 'OFX',
			'statements' => $statements,
		);
	}

	/**
	 * Convert OFX SGML (unclosed leaf tags) into well-formed XML while preserving valid OFX v2 XML
	 *
	 * @param  string $sgml Raw <OFX>...</OFX> string
	 * @return string       Well-formed XML string
	 */
	protected function convertOfxSgmlToXml($sgml)
	{
		$tokens = preg_split('/(<[^>]+>)/', $sgml, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
		if ($tokens === false) {
			return $sgml;
		}

		$out = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
		$stack = array();
		$count = count($tokens);
		for ($i = 0; $i < $count; $i++) {
			$tok = $tokens[$i];
			if ($tok[0] !== '<') {
				continue;
			}

			$isClosing = (strlen($tok) > 1 && $tok[1] === '/');
			$tagName = trim(substr($tok, $isClosing ? 2 : 1, -1));
			$spacePos = strpos($tagName, ' ');
			if ($spacePos !== false) {
				$tagName = substr($tagName, 0, $spacePos);
			}
			if ($tagName === '') {
				continue;
			}

			if ($isClosing) {
				while (!empty($stack) && strcasecmp((string) end($stack), $tagName) !== 0) {
					$unclosed = array_pop($stack);
					$out .= '</'.$unclosed.'>';
				}
				if (!empty($stack)) {
					$matched = array_pop($stack);
					$out .= '</'.$matched.'>';
				}
				continue;
			}

			$out .= '<'.$tagName.'>';

			// Look ahead for inline text content belonging to this tag
			if ($i + 1 < $count && $tokens[$i + 1][0] !== '<') {
				$val = trim($tokens[$i + 1]);
				$i++;
				if ($val !== '') {
					$out .= htmlspecialchars($val, ENT_XML1 | ENT_COMPAT, 'UTF-8');
					$hasExplicitClose = ($i + 1 < $count && strcasecmp($tokens[$i + 1], '</'.$tagName.'>') === 0);
					if ($hasExplicitClose) {
						$i++;
					}
					$out .= '</'.$tagName.'>';
					continue;
				}
			}

			// Tag with empty or whitespace-only text: determine if it is a container or an empty leaf SGML tag
			$parentTag = !empty($stack) ? (string) end($stack) : '';
			$foundCloseBeforeParent = false;
			for ($j = $i + 1; $j < $count; $j++) {
				$look = $tokens[$j];
				if ($look[0] !== '<' || strlen($look) < 3 || $look[1] !== '/') {
					continue;
				}
				$lookName = trim(substr($look, 2, -1));
				if (strcasecmp($lookName, $tagName) === 0) {
					$foundCloseBeforeParent = true;
					break;
				}
				if ($parentTag !== '' && strcasecmp($lookName, $parentTag) === 0) {
					break;
				}
			}
			if ($foundCloseBeforeParent) {
				$stack[] = $tagName;
			} else {
				$out .= '</'.$tagName.'>';
			}
		}

		while (!empty($stack)) {
			$out .= '</'.array_pop($stack).'>';
		}

		return $out;
	}

	/**
	 * Extract one OFX STMTRS / CCSTMTRS block
	 *
	 * @param  SimpleXMLElement $stmtrs      Statement XML node
	 * @param  bool             $isCreditCard True for CCSTMTRS
	 * @return array<string,mixed>           Normalized statement data
	 */
	protected function extractOfxStatement(SimpleXMLElement $stmtrs, $isCreditCard = false)
	{
		$currency = isset($stmtrs->CURDEF) ? trim((string) $stmtrs->CURDEF) : 'EUR';
		$acctNode = $isCreditCard ? (isset($stmtrs->CCACCTFROM) ? $stmtrs->CCACCTFROM : null) : (isset($stmtrs->BANKACCTFROM) ? $stmtrs->BANKACCTFROM : null);

		$bankId = ($acctNode !== null && isset($acctNode->BANKID)) ? trim((string) $acctNode->BANKID) : '';
		$branchId = ($acctNode !== null && isset($acctNode->BRANCHID)) ? trim((string) $acctNode->BRANCHID) : '';
		$acctId = ($acctNode !== null && isset($acctNode->ACCTID)) ? trim((string) $acctNode->ACCTID) : '';

		$iban = '';
		$cleanAcct = strtoupper((string) preg_replace('/\s+/', '', $acctId));
		if (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $cleanAcct)) {
			$iban = $cleanAcct;
		}

		$closingBalance = null;
		if (isset($stmtrs->LEDGERBAL->BALAMT)) {
			$closingBalance = $this->parseNumericAmount((string) $stmtrs->LEDGERBAL->BALAMT);
		}

		$dtFrom = null;
		$dtTo = null;
		$lines = array();
		$totalDebit = 0.0;
		$totalCredit = 0.0;

		if (isset($stmtrs->BANKTRANLIST)) {
			$tranList = $stmtrs->BANKTRANLIST;
			if (isset($tranList->DTSTART)) {
				$dtFrom = $this->parseOfxDate((string) $tranList->DTSTART);
			}
			if (isset($tranList->DTEND)) {
				$dtTo = $this->parseOfxDate((string) $tranList->DTEND);
			}

			if (isset($tranList->STMTTRN)) {
				foreach ($tranList->STMTTRN as $trn) {
					$trnType = isset($trn->TRNTYPE) ? strtoupper(trim((string) $trn->TRNTYPE)) : 'OTHER';
					$bdate = isset($trn->DTPOSTED) ? $this->parseOfxDate((string) $trn->DTPOSTED) : null;
					$vdate = isset($trn->DTUSER) ? $this->parseOfxDate((string) $trn->DTUSER) : (isset($trn->DTAVAIL) ? $this->parseOfxDate((string) $trn->DTAVAIL) : null);
					if ($vdate === null) {
						$vdate = $bdate;
					}
					if ($bdate === null) {
						$bdate = $vdate;
					}
					if ($bdate === null) {
						continue;
					}

					$amount = isset($trn->TRNAMT) ? $this->parseNumericAmount((string) $trn->TRNAMT) : 0.0;
					$fitid = isset($trn->FITID) ? trim((string) $trn->FITID) : '';
					$checkNum = isset($trn->CHECKNUM) ? trim((string) $trn->CHECKNUM) : '';
					$refNum = isset($trn->REFNUM) ? trim((string) $trn->REFNUM) : '';
					$name = isset($trn->NAME) ? trim((string) $trn->NAME) : '';
					$memo = isset($trn->MEMO) ? trim((string) $trn->MEMO) : '';
					$lineCcy = $currency;
					if (isset($trn->CURRENCY->CURSYM) && trim((string) $trn->CURRENCY->CURSYM) !== '') {
						$lineCcy = strtoupper(trim((string) $trn->CURRENCY->CURSYM));
					} elseif (isset($trn->ORIGCURRENCY->CURSYM) && trim((string) $trn->ORIGCURRENCY->CURSYM) !== '') {
						$lineCcy = strtoupper(trim((string) $trn->ORIGCURRENCY->CURSYM));
					}

					// French banks (e.g. CIC/Credit Mutuel "Money 2003 et suivants") place the full label in <NAME>
					// when "Affecter le libelle des operations a la zone Tiers" is checked, and extra details in <MEMO>.
					$label = $name !== '' ? $name : ($memo !== '' ? $memo : $trnType);
					$label = (string) dol_substr($label, 0, 255);
					$note = ($memo !== '' && $memo !== $label) ? $memo : null;

					if ($amount < 0) {
						$totalDebit += abs($amount);
					} else {
						$totalCredit += $amount;
					}

					if ($dtFrom === null || $bdate < $dtFrom) {
						$dtFrom = $bdate;
					}
					if ($dtTo === null || $bdate > $dtTo) {
						$dtTo = $bdate;
					}

					$rawXml = $trn->asXML();

					$lines[] = array(
						'fitid'                 => $fitid !== '' ? $fitid : null,
						'record_type'           => $this->mapOfxRecordType($trnType),
						'record_type_origin'    => $trnType,
						'label'                 => $label,
						'label_origin'          => $name !== '' ? (string) dol_substr($name, 0, 255) : $label,
						'comment'               => null,
						'note'                  => $note,
						'end_to_end_id'         => null,
						'acct_svcr_ref'         => $refNum !== '' ? (string) dol_substr($refNum, 0, 64) : null,
						'mandate_id'            => null,
						'check_number'          => $checkNum !== '' ? (string) dol_substr($checkNum, 0, 32) : null,
						'counterparty_name'     => $name !== '' ? (string) dol_substr($name, 0, 255) : null,
						'counterparty_iban'     => null,
						'counterparty_bic'      => null,
						'remittance_structured' => null,
						'bank_tx_code'          => null,
						'proprietary_code'      => null,
						'bdate'                 => $bdate,
						'vdate'                 => $vdate,
						'original_amount'       => $amount,
						'original_currency'     => $lineCcy,
						'amount'                => $amount,
						'balance'               => null,
						'charges_amount'        => null,
						'datas'                 => is_string($rawXml) ? $rawXml : null,
					);
				}
			}
		}

		$openingBalance = null;
		if ($closingBalance !== null) {
			$openingBalance = round($closingBalance - ($totalCredit - $totalDebit), 2);
		}

		$refExt = '';
		if ($acctId !== '') {
			$refExt = $acctId;
		} elseif ($bankId !== '' || $branchId !== '') {
			$refExt = trim($bankId.'-'.$branchId, '-');
		}
		if ($dtFrom !== null && $dtTo !== null) {
			$periodTag = dol_print_date($dtFrom, '%Y%m%d').'-'.dol_print_date($dtTo, '%Y%m%d');
			$refExt = $refExt !== '' ? $refExt.' ('.$periodTag.')' : $periodTag;
		}

		return array(
			'format'          => 'OFX',
			'ref_ext'         => (string) dol_substr($refExt, 0, 255),
			'iban'            => $iban,
			'bic'             => '',
			'acct_id'         => $acctId,
			'bank_id'         => $bankId,
			'branch_id'       => $branchId,
			'currency'        => $currency,
			'dt_from'         => $dtFrom,
			'dt_to'           => $dtTo,
			'opening_balance' => $openingBalance,
			'closing_balance' => $closingBalance,
			'total_debit'     => round($totalDebit, 2),
			'total_credit'    => round($totalCredit, 2),
			'nb_operations'   => count($lines),
			'lines'           => $lines,
		);
	}

	/**
	 * Parse an ISO 20022 CAMT.053 XML payload
	 *
	 * @param  string $content Raw CAMT.053 XML content
	 * @return array<string,mixed>|null Parsed result or null on error
	 */
	protected function parseCamt053($content)
	{
		$content = $this->toUtf8($this->stripUtf8Bom($content));

		$prevErrors = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$xml = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
		if ($xml === false) {
			$errList = libxml_get_errors();
			libxml_clear_errors();
			libxml_use_internal_errors($prevErrors);
			$this->error = !empty($errList) ? trim($errList[0]->message) : 'ErrorInvalidCamt053XML';
			$this->errors[] = $this->error;
			return null;
		}
		libxml_use_internal_errors($prevErrors);

		$stmtNodes = $xml->xpath("//*[local-name()='BkToCstmrStmt']/*[local-name()='Stmt']");
		if (empty($stmtNodes)) {
			$stmtNodes = $xml->xpath("//*[local-name()='Stmt']");
		}
		if (empty($stmtNodes)) {
			$this->error = 'ErrorNoStatementFoundInFile';
			$this->errors[] = $this->error;
			return null;
		}

		$statements = array();
		foreach ($stmtNodes as $stmt) {
			$statements[] = $this->extractCamt053Statement($stmt);
		}

		return array(
			'format'     => 'CAMT053',
			'statements' => $statements,
		);
	}

	/**
	 * Extract one CAMT.053 <Stmt> element
	 *
	 * @param  SimpleXMLElement $stmt Statement XML node
	 * @return array<string,mixed>      Normalized statement data
	 */
	protected function extractCamt053Statement(SimpleXMLElement $stmt)
	{
		$refExt = $this->xpathText($stmt, "./*[local-name()='Id']");
		$iban = strtoupper((string) preg_replace('/\s+/', '', $this->xpathText($stmt, "./*[local-name()='Acct']/*[local-name()='Id']/*[local-name()='IBAN']")));
		$acctOthr = $this->xpathText($stmt, "./*[local-name()='Acct']/*[local-name()='Id']/*[local-name()='Othr']/*[local-name()='Id']");
		$acctId = $iban !== '' ? $iban : $acctOthr;
		$currency = $this->xpathText($stmt, "./*[local-name()='Acct']/*[local-name()='Ccy']");
		if ($currency === '') {
			$currency = 'EUR';
		}
		$bic = $this->xpathText($stmt, "./*[local-name()='Acct']/*[local-name()='Svcr']/*[local-name()='FinInstnId']/*[local-name()='BICFI']");
		if ($bic === '') {
			$bic = $this->xpathText($stmt, "./*[local-name()='Acct']/*[local-name()='Svcr']/*[local-name()='FinInstnId']/*[local-name()='BIC']");
		}

		$dtFrom = $this->parseIsoDate($this->xpathText($stmt, "./*[local-name()='FrToDt']/*[local-name()='FrDtTm']"));
		$dtTo = $this->parseIsoDate($this->xpathText($stmt, "./*[local-name()='FrToDt']/*[local-name()='ToDtTm']"));

		$openingBalance = null;
		$closingBalance = null;
		$balNodes = $stmt->xpath("./*[local-name()='Bal']");
		if (is_array($balNodes)) {
			foreach ($balNodes as $bal) {
				$code = strtoupper($this->xpathText($bal, "./*[local-name()='Tp']/*[local-name()='CdOrPrtry']/*[local-name()='Cd']"));
				$amtRaw = $this->xpathText($bal, "./*[local-name()='Amt']");
				if ($amtRaw === '') {
					continue;
				}
				$amt = abs($this->parseNumericAmount($amtRaw));
				$ind = strtoupper($this->xpathText($bal, "./*[local-name()='CdtDbtInd']"));
				if ($ind === 'DBIT') {
					$amt = -$amt;
				}
				if (($code === 'OPBD' || $code === 'PRCD') && $openingBalance === null) {
					$openingBalance = $amt;
				} elseif ($code === 'CLBD' && $closingBalance === null) {
					$closingBalance = $amt;
				}
			}
		}

		$lines = array();
		$totalDebit = 0.0;
		$totalCredit = 0.0;

		$ntryNodes = $stmt->xpath("./*[local-name()='Ntry']");
		if (is_array($ntryNodes)) {
			foreach ($ntryNodes as $ntry) {
				$entryLines = $this->extractCamt053Entry($ntry, $currency);
				foreach ($entryLines as $ln) {
					if ($ln['amount'] < 0) {
						$totalDebit += abs((float) $ln['amount']);
					} else {
						$totalCredit += (float) $ln['amount'];
					}
					if ($dtFrom === null || $ln['bdate'] < $dtFrom) {
						$dtFrom = $ln['bdate'];
					}
					if ($dtTo === null || $ln['bdate'] > $dtTo) {
						$dtTo = $ln['bdate'];
					}
					$lines[] = $ln;
				}
			}
		}

		if ($openingBalance === null && $closingBalance !== null) {
			$openingBalance = round($closingBalance - ($totalCredit - $totalDebit), 2);
		}

		return array(
			'format'          => 'CAMT053',
			'ref_ext'         => (string) dol_substr($refExt, 0, 255),
			'iban'            => $iban,
			'bic'             => $bic,
			'acct_id'         => $acctId,
			'bank_id'         => '',
			'branch_id'       => '',
			'currency'        => $currency,
			'dt_from'         => $dtFrom,
			'dt_to'           => $dtTo,
			'opening_balance' => $openingBalance,
			'closing_balance' => $closingBalance,
			'total_debit'     => round($totalDebit, 2),
			'total_credit'    => round($totalCredit, 2),
			'nb_operations'   => count($lines),
			'lines'           => $lines,
		);
	}

	/**
	 * Parse a bank CSV export (CIC/Credit Mutuel and generic bank CSV layouts)
	 *
	 * @param  string $content Raw CSV content
	 * @return array<string,mixed>|null Parsed result or null on error
	 */
	protected function parseCsv($content)
	{
		$content = $this->toUtf8($this->stripUtf8Bom($content));
		$rawLines = preg_split("/\r\n|\n|\r/", $content);
		if (!is_array($rawLines) || empty($rawLines)) {
			$this->error = 'ErrorInvalidCsvContent';
			$this->errors[] = $this->error;
			return null;
		}

		// Collect non-empty lines and detect separator + header row (skipping leading bank metadata lines)
		$nonEmptyLines = array();
		foreach ($rawLines as $rl) {
			if (trim($rl) !== '') {
				$nonEmptyLines[] = $rl;
			}
		}
		if (count($nonEmptyLines) < 2) {
			$this->error = 'ErrorNoStatementFoundInFile';
			$this->errors[] = $this->error;
			return null;
		}

		$delimiter = $this->detectCsvDelimiter($nonEmptyLines);
		$headerIdx = -1;
		$colMap = array();
		$detectedIban = '';
		$detectedAcct = '';

		$limitScan = min(count($nonEmptyLines), 15);
		for ($idx = 0; $idx < $limitScan; $idx++) {
			$row = str_getcsv($nonEmptyLines[$idx], $delimiter, '"', '\\');
			// Scan pre-header metadata lines for IBAN or account number
			foreach ($row as $cell) {
				$cleanCell = strtoupper((string) preg_replace('/\s+/', '', (string) $cell));
				if ($detectedIban === '' && preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $cleanCell)) {
					$detectedIban = $cleanCell;
				} elseif ($detectedAcct === '' && preg_match('/^[0-9]{5}([0-9]{11})$/', $cleanCell, $mRib)) {
					$detectedAcct = $mRib[1];
				} elseif ($detectedAcct === '' && preg_match('/^[0-9]{9,14}$/', $cleanCell)) {
					$detectedAcct = $cleanCell;
				}
			}

			$candidateMap = $this->mapCsvHeaderColumns($row);
			if ($candidateMap['bdate'] !== null && ($candidateMap['debit'] !== null || $candidateMap['credit'] !== null || $candidateMap['amount'] !== null)) {
				$headerIdx = $idx;
				$colMap = $candidateMap;
				break;
			}
		}

		if ($headerIdx < 0) {
			$this->error = 'ErrorCsvHeaderNotRecognized';
			$this->errors[] = $this->error;
			return null;
		}

		$headersRaw = str_getcsv($nonEmptyLines[$headerIdx], $delimiter, '"', '\\');
		$dtFrom = null;
		$dtTo = null;
		$totalDebit = 0.0;
		$totalCredit = 0.0;
		$openingBalance = null;
		$closingBalance = null;
		$lines = array();
		$firstBalance = null;
		$firstAmount = null;

		$totalCount = count($nonEmptyLines);
		for ($idx = $headerIdx + 1; $idx < $totalCount; $idx++) {
			$row = str_getcsv($nonEmptyLines[$idx], $delimiter, '"', '\\');
			if (empty($row) || (count($row) === 1 && trim((string) $row[0]) === '')) {
				continue;
			}

			$bdateRaw = isset($row[$colMap['bdate']]) ? trim((string) $row[$colMap['bdate']]) : '';
			$bdate = $this->parseFlexibleDate($bdateRaw);
			if ($bdate === null) {
				continue;
			}

			$vdate = $bdate;
			if ($colMap['vdate'] !== null && isset($row[$colMap['vdate']])) {
				$parsedVdate = $this->parseFlexibleDate((string) $row[$colMap['vdate']]);
				if ($parsedVdate !== null) {
					$vdate = $parsedVdate;
				}
			}

			$amount = 0.0;
			if ($colMap['amount'] !== null && isset($row[$colMap['amount']]) && trim((string) $row[$colMap['amount']]) !== '') {
				$amount = $this->parseNumericAmount((string) $row[$colMap['amount']]);
				if ($colMap['side'] !== null && isset($row[$colMap['side']])) {
					$sideVal = strtoupper(trim((string) $row[$colMap['side']]));
					if ($sideVal === 'D' || $sideVal === 'DEBIT' || $sideVal === 'DBIT') {
						$amount = -abs($amount);
					} elseif ($sideVal === 'C' || $sideVal === 'CREDIT' || $sideVal === 'CRDT') {
						$amount = abs($amount);
					}
				}
			} else {
				$debStr = ($colMap['debit'] !== null && isset($row[$colMap['debit']])) ? trim((string) $row[$colMap['debit']]) : '';
				$crdStr = ($colMap['credit'] !== null && isset($row[$colMap['credit']])) ? trim((string) $row[$colMap['credit']]) : '';
				$debVal = ($debStr !== '') ? abs($this->parseNumericAmount($debStr)) : 0.0;
				$crdVal = ($crdStr !== '') ? abs($this->parseNumericAmount($crdStr)) : 0.0;
				$amount = ($crdVal > 0 && $debVal == 0.0) ? $crdVal : (($debVal > 0 && $crdVal == 0.0) ? -$debVal : ($crdVal - $debVal));
			}

			$labelRaw = ($colMap['label'] !== null && isset($row[$colMap['label']])) ? trim((string) $row[$colMap['label']]) : '';
			$noteRaw = ($colMap['note'] !== null && isset($row[$colMap['note']])) ? trim((string) $row[$colMap['note']]) : '';
			$cpName = ($colMap['counterparty'] !== null && isset($row[$colMap['counterparty']])) ? trim((string) $row[$colMap['counterparty']]) : '';
			$refVal = ($colMap['ref'] !== null && isset($row[$colMap['ref']])) ? trim((string) $row[$colMap['ref']]) : '';
			$ccy = ($colMap['currency'] !== null && isset($row[$colMap['currency']]) && trim((string) $row[$colMap['currency']]) !== '') ? strtoupper(trim((string) $row[$colMap['currency']])) : 'EUR';

			$rowBalance = null;
			if ($colMap['balance'] !== null && isset($row[$colMap['balance']]) && trim((string) $row[$colMap['balance']]) !== '') {
				$rowBalance = $this->parseNumericAmount((string) $row[$colMap['balance']]);
				if ($firstBalance === null) {
					$firstBalance = $rowBalance;
					$firstAmount = $amount;
				}
				$closingBalance = $rowBalance;
			}

			$label = $labelRaw !== '' ? $labelRaw : ($noteRaw !== '' ? $noteRaw : ($cpName !== '' ? $cpName : 'CSV'));
			$label = (string) dol_substr($label, 0, 255);
			$note = ($noteRaw !== '' && $noteRaw !== $label) ? $noteRaw : null;

			if ($amount < 0) {
				$totalDebit += abs($amount);
			} else {
				$totalCredit += $amount;
			}

			if ($dtFrom === null || $bdate < $dtFrom) {
				$dtFrom = $bdate;
			}
			if ($dtTo === null || $bdate > $dtTo) {
				$dtTo = $bdate;
			}

			$assoc = array();
			foreach ($headersRaw as $cIdx => $hName) {
				$key = trim((string) $hName);
				if ($key === '') {
					$key = 'col_'.$cIdx;
				}
				$assoc[$key] = isset($row[$cIdx]) ? $row[$cIdx] : '';
			}
			$jsonDatas = json_encode($assoc);

			$lines[] = array(
				'fitid'                 => null,
				'record_type'           => ($amount < 0 ? 'DEBIT' : 'CREDIT'),
				'record_type_origin'    => 'CSV',
				'label'                 => $label,
				'label_origin'          => $label,
				'comment'               => null,
				'note'                  => $note,
				'end_to_end_id'         => ($refVal !== '' && strtoupper($refVal) !== 'NOTPROVIDED') ? (string) dol_substr($refVal, 0, 64) : null,
				'acct_svcr_ref'         => null,
				'mandate_id'            => null,
				'check_number'          => null,
				'counterparty_name'     => $cpName !== '' ? (string) dol_substr($cpName, 0, 255) : null,
				'counterparty_iban'     => null,
				'counterparty_bic'      => null,
				'remittance_structured' => null,
				'bank_tx_code'          => null,
				'proprietary_code'      => null,
				'bdate'                 => $bdate,
				'vdate'                 => $vdate,
				'original_amount'       => $amount,
				'original_currency'     => $ccy,
				'amount'                => $amount,
				'balance'               => $rowBalance,
				'charges_amount'        => null,
				'datas'                 => is_string($jsonDatas) ? $jsonDatas : null,
			);
		}

		if (empty($lines)) {
			$this->error = 'ErrorNoStatementFoundInFile';
			$this->errors[] = $this->error;
			return null;
		}

		if ($firstBalance !== null && $firstAmount !== null) {
			$openingBalance = round($firstBalance - $firstAmount, 2);
		}

		$refExt = '';
		if ($dtFrom !== null && $dtTo !== null) {
			$refExt = 'CSV '.dol_print_date($dtFrom, '%Y%m%d').'-'.dol_print_date($dtTo, '%Y%m%d');
		}

		return array(
			'format'     => 'CSV',
			'statements' => array(array(
				'format'          => 'CSV',
				'ref_ext'         => $refExt,
				'iban'            => $detectedIban,
				'bic'             => '',
				'acct_id'         => $detectedAcct !== '' ? $detectedAcct : $detectedIban,
				'bank_id'         => '',
				'branch_id'       => '',
				'currency'        => 'EUR',
				'dt_from'         => $dtFrom,
				'dt_to'           => $dtTo,
				'opening_balance' => $openingBalance,
				'closing_balance' => $closingBalance,
				'total_debit'     => round($totalDebit, 2),
				'total_credit'    => round($totalCredit, 2),
				'nb_operations'   => count($lines),
				'lines'           => $lines,
			)),
		);
	}

	/**
	 * Detect CSV field delimiter (semicolon, comma, or tab) from sample lines
	 *
	 * @param  string[] $lines Non-empty CSV lines
	 * @return string          Delimiter character
	 */
	protected function detectCsvDelimiter(array $lines)
	{
		$candidates = array(';', ',', "\t");
		$sample = implode("\n", array_slice($lines, 0, 10));
		$bestDelim = ';';
		$bestScore = -1;
		foreach ($candidates as $delim) {
			$score = substr_count($sample, $delim);
			if ($score > $bestScore) {
				$bestScore = $score;
				$bestDelim = $delim;
			}
		}
		return $bestDelim;
	}

	/**
	 * Map CSV header cells (case- and accent-insensitive) to normalized column indices
	 *
	 * @param  array<int,string|null> $headers Header row cells
	 * @return array<string,int|null>          Column index map
	 */
	protected function mapCsvHeaderColumns(array $headers)
	{
		$map = array(
			'bdate'        => null,
			'vdate'        => null,
			'label'        => null,
			'note'         => null,
			'debit'        => null,
			'credit'       => null,
			'amount'       => null,
			'side'         => null,
			'balance'      => null,
			'currency'     => null,
			'counterparty' => null,
			'ref'          => null,
		);

		foreach ($headers as $idx => $rawHeader) {
			$norm = $this->normalizeHeaderName((string) $rawHeader);
			if ($norm === '') {
				continue;
			}
			if ($map['vdate'] === null && in_array($norm, array('date de valeur', 'date valeur', 'valeur', 'value date', 'vdate', 'date_value', 'dateval'))) {
				$map['vdate'] = (int) $idx;
			} elseif ($map['bdate'] === null && in_array($norm, array('date', 'date operation', 'date d operation', 'date comptable', 'date op', 'booking date', 'bdate', 'date_operation', 'dateop', 'operation date', 'settlement date'))) {
				$map['bdate'] = (int) $idx;
			} elseif ($map['debit'] === null && in_array($norm, array('debit', 'montant debit', 'amount_debit', 'amount debit', 'sortie'))) {
				$map['debit'] = (int) $idx;
			} elseif ($map['credit'] === null && in_array($norm, array('credit', 'montant credit', 'amount_credit', 'amount credit', 'entree'))) {
				$map['credit'] = (int) $idx;
			} elseif ($map['amount'] === null && in_array($norm, array('montant', 'amount', 'montant eur', 'amount eur', 'total', 'montant ht', 'montant ttc'))) {
				$map['amount'] = (int) $idx;
			} elseif ($map['side'] === null && in_array($norm, array('sens', 'side', 'type montant'))) {
				$map['side'] = (int) $idx;
			} elseif ($map['balance'] === null && in_array($norm, array('solde', 'balance', 'solde apres operation', 'running balance'))) {
				$map['balance'] = (int) $idx;
			} elseif ($map['currency'] === null && in_array($norm, array('devise', 'currency', 'monnaie', 'cur'))) {
				$map['currency'] = (int) $idx;
			} elseif ($map['counterparty'] === null && in_array($norm, array('tiers', 'contrepartie', 'counterparty', 'counterparty name', 'beneficiaire', 'emetteur', 'nom contrepartie'))) {
				$map['counterparty'] = (int) $idx;
			} elseif ($map['ref'] === null && in_array($norm, array('reference', 'ref', 'endtoendid', 'end_to_end_id', 'ref iso', 'numero operation'))) {
				$map['ref'] = (int) $idx;
			} elseif ($map['label'] === null && in_array($norm, array('libelle', 'libelle operation', 'libelle complet', 'intitule', 'description', 'label', 'wording', 'detail', 'details'))) {
				$map['label'] = (int) $idx;
			} elseif ($map['note'] === null && in_array($norm, array('note', 'notes', 'complement', 'motif', 'comment', 'commentaire', 'libelle complementaire'))) {
				$map['note'] = (int) $idx;
			}
		}

		return $map;
	}

	/**
	 * Normalize a CSV header string (lowercase, unaccented, single spaces)
	 *
	 * @param  string $header Raw header name
	 * @return string         Normalized header
	 */
	protected function normalizeHeaderName($header)
	{
		$str = dol_string_unaccent(trim($header));
		$str = dol_strtolower($str);
		$str = (string) preg_replace('/[\'’_\-]+/', ' ', $str);
		$str = (string) preg_replace('/\s+/', ' ', $str);
		return trim($str);
	}

	/**
	 * Parse DD/MM/YYYY, DD-MM-YYYY, DD.MM.YYYY or YYYY-MM-DD date string into timestamp
	 *
	 * @param  string   $raw Raw date string
	 * @return int|null      Timestamp at 12:00:00 or null
	 */
	protected function parseFlexibleDate($raw)
	{
		$raw = trim($raw);
		if (preg_match('/^(\d{4})[-\/](\d{2})[-\/](\d{2})/', $raw, $m)) {
			return (int) dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
		}
		if (preg_match('/^(\d{2})[\/\-\.](\d{2})[\/\-\.](\d{4})/', $raw, $m)) {
			return (int) dol_mktime(12, 0, 0, (int) $m[2], (int) $m[1], (int) $m[3]);
		}
		if (preg_match('/^(\d{2})[\/\-\.](\d{2})[\/\-\.](\d{2})$/', $raw, $m)) {
			return (int) dol_mktime(12, 0, 0, (int) $m[2], (int) $m[1], 2000 + (int) $m[3]);
		}
		return null;
	}

	/**
	 * Extract one or more normalized lines from a CAMT.053 <Ntry> node
	 *
	 * @param  SimpleXMLElement $ntry            <Ntry> node
	 * @param  string           $defaultCurrency Statement currency
	 * @return array<int,array<string,mixed>>    Normalized lines
	 */
	protected function extractCamt053Entry(SimpleXMLElement $ntry, $defaultCurrency)
	{
		$ntryAmtNodes = $ntry->xpath("./*[local-name()='Amt']");
		$ntryAmtRaw = !empty($ntryAmtNodes) ? trim((string) $ntryAmtNodes[0]) : '0';
		$ntryCcy = (!empty($ntryAmtNodes) && isset($ntryAmtNodes[0]['Ccy'])) ? strtoupper(trim((string) $ntryAmtNodes[0]['Ccy'])) : $defaultCurrency;
		$ntryInd = strtoupper($this->xpathText($ntry, "./*[local-name()='CdtDbtInd']"));
		$ntrySignedAmount = abs($this->parseNumericAmount($ntryAmtRaw));
		if ($ntryInd === 'DBIT') {
			$ntrySignedAmount = -$ntrySignedAmount;
		}

		$bdate = $this->parseIsoDate($this->xpathText($ntry, "./*[local-name()='BookgDt']/*[local-name()='Dt']"));
		if ($bdate === null) {
			$bdate = $this->parseIsoDate($this->xpathText($ntry, "./*[local-name()='BookgDt']/*[local-name()='DtTm']"));
		}
		$vdate = $this->parseIsoDate($this->xpathText($ntry, "./*[local-name()='ValDt']/*[local-name()='Dt']"));
		if ($vdate === null) {
			$vdate = $this->parseIsoDate($this->xpathText($ntry, "./*[local-name()='ValDt']/*[local-name()='DtTm']"));
		}
		if ($vdate === null) {
			$vdate = $bdate;
		}
		if ($bdate === null) {
			$bdate = $vdate;
		}
		if ($bdate === null) {
			return array();
		}

		$ntryAcctSvcrRef = $this->xpathText($ntry, "./*[local-name()='AcctSvcrRef']");
		if ($ntryAcctSvcrRef === '') {
			$ntryAcctSvcrRef = $this->xpathText($ntry, "./*[local-name()='NtryRef']");
		}

		$domnCd = $this->xpathText($ntry, "./*[local-name()='BkTxCd']/*[local-name()='Domn']/*[local-name()='Cd']");
		$fmlyCd = $this->xpathText($ntry, "./*[local-name()='BkTxCd']/*[local-name()='Domn']/*[local-name()='Fmly']/*[local-name()='Cd']");
		$subFmlyCd = $this->xpathText($ntry, "./*[local-name()='BkTxCd']/*[local-name()='Domn']/*[local-name()='Fmly']/*[local-name()='SubFmlyCd']");
		$bankTxParts = array_filter(array($domnCd, $fmlyCd, $subFmlyCd), function ($v) {
			return $v !== '';
		});
		$bankTxCode = implode('-', $bankTxParts);
		$proprietaryCode = $this->xpathText($ntry, "./*[local-name()='BkTxCd']/*[local-name()='Prtry']/*[local-name()='Cd']");
		$addtlNtryInf = $this->xpathText($ntry, "./*[local-name()='AddtlNtryInf']");

		$chargesAmt = null;
		$chrgsRaw = $this->xpathText($ntry, "./*[local-name()='Chrgs']/*[local-name()='TtlChrgsAndTaxAmt']");
		if ($chrgsRaw === '') {
			$chrgsRaw = $this->xpathText($ntry, "./*[local-name()='Chrgs']/*[local-name()='Rcrd']/*[local-name()='Amt']");
		}
		if ($chrgsRaw !== '') {
			$chargesAmt = abs($this->parseNumericAmount($chrgsRaw));
		}

		$rawXml = $ntry->asXML();
		$rawDatas = is_string($rawXml) ? $rawXml : null;

		$txNodes = $ntry->xpath("./*[local-name()='NtryDtls']/*[local-name()='TxDtls']");
		if (!is_array($txNodes) || empty($txNodes)) {
			$label = $addtlNtryInf !== '' ? $addtlNtryInf : ($bankTxCode !== '' ? $bankTxCode : ($proprietaryCode !== '' ? $proprietaryCode : 'CAMT.053'));
			return array(array(
				'fitid'                 => null,
				'record_type'           => $this->mapCamtRecordType($bankTxCode, $ntryInd),
				'record_type_origin'    => $bankTxCode !== '' ? $bankTxCode : ($proprietaryCode !== '' ? $proprietaryCode : $ntryInd),
				'label'                 => (string) dol_substr($label, 0, 255),
				'label_origin'          => (string) dol_substr($label, 0, 255),
				'comment'               => null,
				'note'                  => null,
				'end_to_end_id'         => null,
				'acct_svcr_ref'         => $ntryAcctSvcrRef !== '' ? (string) dol_substr($ntryAcctSvcrRef, 0, 64) : null,
				'mandate_id'            => null,
				'check_number'          => null,
				'counterparty_name'     => null,
				'counterparty_iban'     => null,
				'counterparty_bic'      => null,
				'remittance_structured' => null,
				'bank_tx_code'          => $bankTxCode !== '' ? (string) dol_substr($bankTxCode, 0, 16) : null,
				'proprietary_code'      => $proprietaryCode !== '' ? (string) dol_substr($proprietaryCode, 0, 32) : null,
				'bdate'                 => $bdate,
				'vdate'                 => $vdate,
				'original_amount'       => $ntrySignedAmount,
				'original_currency'     => $ntryCcy,
				'amount'                => $ntrySignedAmount,
				'balance'               => null,
				'charges_amount'        => $chargesAmt,
				'datas'                 => $rawDatas,
			));
		}

		$result = array();
		$txCount = count($txNodes);
		foreach ($txNodes as $tx) {
			$txAmtNodes = $tx->xpath("./*[local-name()='Amt']");
			$txInd = strtoupper($this->xpathText($tx, "./*[local-name()='CdtDbtInd']"));
			if ($txInd === '') {
				$txInd = $ntryInd;
			}

			if (!empty($txAmtNodes)) {
				$txAmtRaw = trim((string) $txAmtNodes[0]);
				$txCcy = isset($txAmtNodes[0]['Ccy']) ? strtoupper(trim((string) $txAmtNodes[0]['Ccy'])) : $ntryCcy;
				$txSignedAmount = abs($this->parseNumericAmount($txAmtRaw));
				if ($txInd === 'DBIT') {
					$txSignedAmount = -$txSignedAmount;
				}
			} else {
				$txCcy = $ntryCcy;
				$txSignedAmount = ($txCount === 1) ? $ntrySignedAmount : 0.0;
			}

			$endToEndId = $this->xpathText($tx, "./*[local-name()='Refs']/*[local-name()='EndToEndId']");
			if (strtoupper($endToEndId) === 'NOTPROVIDED') {
				$endToEndId = '';
			}
			$txAcctSvcrRef = $this->xpathText($tx, "./*[local-name()='Refs']/*[local-name()='AcctSvcrRef']");
			if ($txAcctSvcrRef === '') {
				$txAcctSvcrRef = $ntryAcctSvcrRef;
			}
			$mandateId = $this->xpathText($tx, "./*[local-name()='Refs']/*[local-name()='MndtId']");
			$checkNumber = $this->xpathText($tx, "./*[local-name()='Refs']/*[local-name()='ChqNb']");

			// Counterparty (Creditor on DBIT, Debtor on CRDT, fallback to opposite)
			$partyRole = ($txInd === 'DBIT') ? 'Cdtr' : 'Dbtr';
			$altRole = ($txInd === 'DBIT') ? 'Dbtr' : 'Cdtr';

			$cpName = $this->extractCamtPartyName($tx, $partyRole);
			if ($cpName === '') {
				$cpName = $this->extractCamtPartyName($tx, $altRole);
			}
			$cpIban = $this->extractCamtPartyIban($tx, $partyRole);
			if ($cpIban === '') {
				$cpIban = $this->extractCamtPartyIban($tx, $altRole);
			}

			$agentRole = ($txInd === 'DBIT') ? 'CdtrAgt' : 'DbtrAgt';
			$cpBic = $this->xpathText($tx, "./*[local-name()='RltdAgts']/*[local-name()='".$agentRole."']/*[local-name()='FinInstnId']/*[local-name()='BICFI']");
			if ($cpBic === '') {
				$cpBic = $this->xpathText($tx, "./*[local-name()='RltdAgts']/*[local-name()='".$agentRole."']/*[local-name()='FinInstnId']/*[local-name()='BIC']");
			}

			$ustrdParts = array();
			$ustrdNodes = $tx->xpath("./*[local-name()='RmtInf']/*[local-name()='Ustrd']");
			if (is_array($ustrdNodes)) {
				foreach ($ustrdNodes as $unode) {
					$utxt = trim((string) $unode);
					if ($utxt !== '') {
						$ustrdParts[] = $utxt;
					}
				}
			}
			$ustrd = implode(' ', $ustrdParts);
			$strdRef = $this->xpathText($tx, "./*[local-name()='RmtInf']/*[local-name()='Strd']/*[local-name()='CdtrRefInf']/*[local-name()='Ref']");
			$addtlTxInf = $this->xpathText($tx, "./*[local-name()='AddtlTxInf']");

			$labelParts = array();
			if ($cpName !== '') {
				$labelParts[] = $cpName;
			}
			if ($ustrd !== '') {
				$labelParts[] = $ustrd;
			} elseif ($addtlTxInf !== '') {
				$labelParts[] = $addtlTxInf;
			} elseif ($addtlNtryInf !== '') {
				$labelParts[] = $addtlNtryInf;
			}
			$label = !empty($labelParts) ? implode(' - ', $labelParts) : ($bankTxCode !== '' ? $bankTxCode : 'CAMT.053');
			$noteParts = array_filter(array($ustrd, $addtlTxInf, ($addtlNtryInf !== '' && $addtlNtryInf !== $label ? $addtlNtryInf : '')), function ($v) {
				return $v !== '';
			});
			$note = !empty($noteParts) ? implode("\n", array_unique($noteParts)) : null;

			$txRawXml = ($txCount > 1) ? $tx->asXML() : $rawDatas;

			$result[] = array(
				'fitid'                 => null,
				'record_type'           => $this->mapCamtRecordType($bankTxCode, $txInd),
				'record_type_origin'    => $bankTxCode !== '' ? $bankTxCode : ($proprietaryCode !== '' ? $proprietaryCode : $txInd),
				'label'                 => (string) dol_substr($label, 0, 255),
				'label_origin'          => (string) dol_substr($label, 0, 255),
				'comment'               => null,
				'note'                  => ($note !== null && $note !== $label) ? $note : null,
				'end_to_end_id'         => $endToEndId !== '' ? (string) dol_substr($endToEndId, 0, 64) : null,
				'acct_svcr_ref'         => $txAcctSvcrRef !== '' ? (string) dol_substr($txAcctSvcrRef, 0, 64) : null,
				'mandate_id'            => $mandateId !== '' ? (string) dol_substr($mandateId, 0, 64) : null,
				'check_number'          => $checkNumber !== '' ? (string) dol_substr($checkNumber, 0, 32) : null,
				'counterparty_name'     => $cpName !== '' ? (string) dol_substr($cpName, 0, 255) : null,
				'counterparty_iban'     => $cpIban !== '' ? (string) dol_substr($cpIban, 0, 34) : null,
				'counterparty_bic'      => $cpBic !== '' ? (string) dol_substr($cpBic, 0, 11) : null,
				'remittance_structured' => $strdRef !== '' ? (string) dol_substr($strdRef, 0, 140) : null,
				'bank_tx_code'          => $bankTxCode !== '' ? (string) dol_substr($bankTxCode, 0, 16) : null,
				'proprietary_code'      => $proprietaryCode !== '' ? (string) dol_substr($proprietaryCode, 0, 32) : null,
				'bdate'                 => $bdate,
				'vdate'                 => $vdate,
				'original_amount'       => $txSignedAmount,
				'original_currency'     => $txCcy,
				'amount'                => $txSignedAmount,
				'balance'               => null,
				'charges_amount'        => ($txCount === 1) ? $chargesAmt : null,
				'datas'                 => is_string($txRawXml) ? $txRawXml : null,
			);
		}

		return $result;
	}

	/**
	 * Find matching Dolibarr reconcilable bank account by IBAN or account number
	 *
	 * @param  string $iban   IBAN from file
	 * @param  string $acctId Account number / ID from file
	 * @return int            Matching llx_bank_account.rowid, or 0 if not found
	 */
	public function detectMatchingBankAccount($iban, $acctId = '')
	{
		$cleanIban = strtoupper((string) preg_replace('/\s+/', '', $iban));
		$cleanAcct = strtoupper((string) preg_replace('/\s+/', '', $acctId));
		if ($cleanIban === '' && $cleanAcct === '') {
			return 0;
		}

		$sql = "SELECT rowid, iban_prefix, number FROM ".MAIN_DB_PREFIX."bank_account";
		$sql .= " WHERE entity IN (".getEntity('bank_account').") AND clos = 0 AND rappro = 1";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$dbIban = strtoupper((string) preg_replace('/\s+/', '', (string) $obj->iban_prefix));
				$dbNum = strtoupper((string) preg_replace('/\s+/', '', (string) $obj->number));
				if ($cleanIban !== '' && $dbIban !== '' && $cleanIban === $dbIban) {
					$this->db->free($resql);
					return (int) $obj->rowid;
				}
				if ($cleanAcct !== '' && ($cleanAcct === $dbIban || ($dbNum !== '' && $cleanAcct === $dbNum))) {
					$this->db->free($resql);
					return (int) $obj->rowid;
				}
			}
			$this->db->free($resql);
		}

		return 0;
	}

	/**
	 * Check whether each parsed line already exists in llx_bank_import for the given bank account.
	 * Annotates each line with 'is_duplicate' => bool and returns summary counts.
	 *
	 * @param  int                         $accountId Dolibarr llx_bank_account.rowid
	 * @param  array<int,array<string,mixed>> $lines     Parsed lines (modified in place with 'is_duplicate')
	 * @return array{total:int,new:int,duplicate:int}   Summary counts
	 */
	public function markDuplicates($accountId, array &$lines)
	{
		$stats = array('total' => count($lines), 'new' => 0, 'duplicate' => 0);
		if ($accountId <= 0 || empty($lines)) {
			$stats['new'] = count($lines);
			foreach ($lines as &$ln) {
				$ln['is_duplicate'] = false;
			}
			return $stats;
		}

		$seenInBatch = array(
			'fitid'    => array(),
			'svcr'     => array(),
			'fallback' => array(),
		);

		foreach ($lines as &$ln) {
			$isDup = false;
			$fitid = !empty($ln['fitid']) ? (string) $ln['fitid'] : '';
			$svcr = !empty($ln['acct_svcr_ref']) ? (string) $ln['acct_svcr_ref'] : '';
			$e2e = !empty($ln['end_to_end_id']) ? (string) $ln['end_to_end_id'] : '';
			$bdateYmd = dol_print_date((int) $ln['bdate'], '%Y-%m-%d');
			$amt = (float) $ln['amount'];
			$debit = $amt < 0 ? round(abs($amt), 8) : 0.0;
			$credit = $amt > 0 ? round($amt, 8) : 0.0;

			if ($fitid !== '') {
				if (isset($seenInBatch['fitid'][$fitid])) {
					$isDup = true;
				} else {
					$seenInBatch['fitid'][$fitid] = true;
					$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."bank_import";
					$sql .= " WHERE id_account = ".((int) $accountId)." AND fitid = '".$this->db->escape($fitid)."' AND deleted_date IS NULL LIMIT 1";
					$isDup = $this->existsQuery($sql);
				}
			} elseif ($svcr !== '') {
				if (isset($seenInBatch['svcr'][$svcr])) {
					$isDup = true;
				} else {
					$seenInBatch['svcr'][$svcr] = true;
					$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."bank_import";
					$sql .= " WHERE id_account = ".((int) $accountId)." AND acct_svcr_ref = '".$this->db->escape($svcr)."' AND deleted_date IS NULL LIMIT 1";
					$isDup = $this->existsQuery($sql);
				}
			} else {
				$fbKey = $bdateYmd.'|'.number_format($debit, 2, '.', '').'|'.number_format($credit, 2, '.', '').'|'.$e2e.'|'.(string) $ln['label'];
				$seenInBatch['fallback'][$fbKey] = isset($seenInBatch['fallback'][$fbKey]) ? ($seenInBatch['fallback'][$fbKey] + 1) : 1;
				$occIndex = $seenInBatch['fallback'][$fbKey];

				$sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."bank_import";
				$sql .= " WHERE id_account = ".((int) $accountId);
				$sql .= " AND bdate = '".$this->db->escape($bdateYmd)."'";
				$sql .= " AND ROUND(amount_debit, 2) = ".price2num(round($debit, 2));
				$sql .= " AND ROUND(amount_credit, 2) = ".price2num(round($credit, 2));
				if ($e2e !== '') {
					$sql .= " AND end_to_end_id = '".$this->db->escape($e2e)."'";
				} else {
					$sql .= " AND label = '".$this->db->escape((string) $ln['label'])."'";
				}
				$sql .= " AND deleted_date IS NULL";

				$existingCount = 0;
				$resql = $this->db->query($sql);
				if ($resql) {
					$obj = $this->db->fetch_object($resql);
					if ($obj) {
						$existingCount = (int) $obj->nb;
					}
					$this->db->free($resql);
				}
				if ($existingCount >= $occIndex) {
					$isDup = true;
				}
			}

			$ln['is_duplicate'] = $isDup;
			if ($isDup) {
				$stats['duplicate']++;
			} else {
				$stats['new']++;
			}
		}

		return $stats;
	}

	/**
	 * Import parsed statements strictly into Dolibarr llx_bank_import staging table (never creates llx_bank_record).
	 * Imported lines stay unlinked (fk_bank_record_statement = NULL) until attached to an official statement via auto_link_lines().
	 *
	 * @param  User                $user        User performing import
	 * @param  int                 $accountId   Target llx_bank_account.rowid
	 * @param  array<string,mixed> $parsed      Payload from parseFile() / parseContent()
	 * @param  int[]               $categoryIds Optional category IDs to assign to each newly imported line
	 * @return array<string,mixed>|null         Summary ('inserted', 'duplicates', 'import_key', 'inserted_ids') or null on error
	 */
	public function importStatements(User $user, $accountId, array $parsed, array $categoryIds = array())
	{
		$this->error = '';
		$this->errors = array();

		if ($accountId <= 0 || empty($parsed['statements']) || !is_array($parsed['statements'])) {
			$this->error = 'ErrorMandatoryParametersNotProvided';
			$this->errors[] = $this->error;
			return null;
		}

		$importKey = dol_print_date(dol_now(), '%Y%m%d%H%M%S');
		$inserted = 0;
		$duplicates = 0;
		$insertedIds = array();
		$cleanCategoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), function ($v) {
			return $v > 0;
		})));

		$this->db->begin();

		foreach ($parsed['statements'] as $stmtData) {
			$lines = isset($stmtData['lines']) && is_array($stmtData['lines']) ? $stmtData['lines'] : array();
			$this->markDuplicates($accountId, $lines);

			foreach ($lines as $ln) {
				if (!empty($ln['is_duplicate'])) {
					$duplicates++;
					continue;
				}

				$line = new BankRecordLine($this->db);
				$line->id_account = (int) $accountId;
				$line->fk_bank_record_import = null;
				$line->fk_bank_record_statement = null;
				$line->fitid = $ln['fitid'];
				$line->record_type = $ln['record_type'];
				$line->record_type_origin = $ln['record_type_origin'];
				$line->label = (string) $ln['label'];
				$line->label_origin = $ln['label_origin'];
				$line->comment = $ln['comment'];
				$line->note = $ln['note'];
				$line->end_to_end_id = $ln['end_to_end_id'];
				$line->acct_svcr_ref = $ln['acct_svcr_ref'];
				$line->mandate_id = $ln['mandate_id'];
				$line->check_number = $ln['check_number'];
				$line->counterparty_name = $ln['counterparty_name'];
				$line->counterparty_iban = $ln['counterparty_iban'];
				$line->counterparty_bic = $ln['counterparty_bic'];
				$line->remittance_structured = $ln['remittance_structured'];
				$line->bank_tx_code = $ln['bank_tx_code'];
				$line->proprietary_code = $ln['proprietary_code'];
				$line->bdate = (int) $ln['bdate'];
				$line->vdate = (int) $ln['vdate'];
				$line->original_amount = $ln['original_amount'];
				$line->original_currency = $ln['original_currency'];
				$line->amount = (float) $ln['amount'];
				$line->balance = $ln['balance'];
				$line->charges_amount = $ln['charges_amount'];
				$line->status = BankRecordLine::STATUS_IMPORTED;
				$line->import_key = $importKey;
				$line->datas = $ln['datas'];

				$lineId = $line->create($user);
				if ($lineId < 0) {
					$this->error = $line->error;
					$this->errors = array_merge($this->errors, $line->errors);
					$this->db->rollback();
					return null;
				}
				if (!empty($cleanCategoryIds) && isModEnabled('category')) {
					$line->setCategories($cleanCategoryIds);
				}
				$insertedIds[] = (int) $lineId;
				$inserted++;
			}
		}

		$this->db->commit();

		return array(
			'inserted'     => $inserted,
			'duplicates'   => $duplicates,
			'import_key'   => $importKey,
			'inserted_ids' => $insertedIds,
		);
	}

	/**
	 * Execute a SELECT ... LIMIT 1 and return whether at least one row exists
	 *
	 * @param  string $sql SQL query
	 * @return bool        True if a row exists
	 */
	protected function existsQuery($sql)
	{
		$resql = $this->db->query($sql);
		if (!$resql) {
			return false;
		}
		$exists = ($this->db->num_rows($resql) > 0);
		$this->db->free($resql);
		return $exists;
	}

	/**
	 * Extract trimmed text for the first node matching an XPath query
	 *
	 * @param  SimpleXMLElement $node  Parent XML node
	 * @param  string           $xpath Relative XPath
	 * @return string                  Trimmed value or ''
	 */
	protected function xpathText(SimpleXMLElement $node, $xpath)
	{
		$res = $node->xpath($xpath);
		if (is_array($res) && !empty($res)) {
			return trim((string) $res[0]);
		}
		return '';
	}

	/**
	 * Extract CAMT.053 party name (<RltdPties>/<Role>/<Nm> or <Pty>/<Nm>)
	 *
	 * @param  SimpleXMLElement $tx   <TxDtls> node
	 * @param  string           $role 'Cdtr' or 'Dbtr'
	 * @return string                 Party name or ''
	 */
	protected function extractCamtPartyName(SimpleXMLElement $tx, $role)
	{
		$nm = $this->xpathText($tx, "./*[local-name()='RltdPties']/*[local-name()='".$role."']/*[local-name()='Nm']");
		if ($nm === '') {
			$nm = $this->xpathText($tx, "./*[local-name()='RltdPties']/*[local-name()='".$role."']/*[local-name()='Pty']/*[local-name()='Nm']");
		}
		return $nm;
	}

	/**
	 * Extract CAMT.053 party IBAN (<RltdPties>/<RoleAcct>/<Id>/<IBAN>)
	 *
	 * @param  SimpleXMLElement $tx   <TxDtls> node
	 * @param  string           $role 'Cdtr' or 'Dbtr'
	 * @return string                 Party IBAN or ''
	 */
	protected function extractCamtPartyIban(SimpleXMLElement $tx, $role)
	{
		$iban = $this->xpathText($tx, "./*[local-name()='RltdPties']/*[local-name()='".$role."Acct']/*[local-name()='Id']/*[local-name()='IBAN']");
		return strtoupper((string) preg_replace('/\s+/', '', $iban));
	}

	/**
	 * Parse OFX date string (YYYYMMDD...) into Dolibarr timestamp at 12:00:00
	 *
	 * @param  string   $raw Raw OFX date
	 * @return int|null      Timestamp or null
	 */
	protected function parseOfxDate($raw)
	{
		$raw = trim($raw);
		if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $raw, $m)) {
			return (int) dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
		}
		return null;
	}

	/**
	 * Parse ISO 8601 date/datetime string (YYYY-MM-DD...) into Dolibarr timestamp at 12:00:00
	 *
	 * @param  string   $raw Raw ISO date
	 * @return int|null      Timestamp or null
	 */
	protected function parseIsoDate($raw)
	{
		$raw = trim($raw);
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m)) {
			return (int) dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
		}
		return null;
	}

	/**
	 * Parse numeric amount string supporting dot or comma decimal separators
	 *
	 * @param  string $raw Raw amount string
	 * @return float       Float value
	 */
	protected function parseNumericAmount($raw)
	{
		$clean = str_ireplace(array('EUR', '€', ' ', "\xC2\xA0"), '', trim($raw));
		if (strpos($clean, ',') !== false && strpos($clean, '.') === false) {
			$clean = str_replace(',', '.', $clean);
		} else {
			$clean = str_replace(',', '', $clean);
		}
		return (float) $clean;
	}

	/**
	 * Map OFX TRNTYPE to Dolibarr bank_import.record_type
	 *
	 * @param  string $trntype OFX TRNTYPE
	 * @return string          Normalized record type
	 */
	protected function mapOfxRecordType($trntype)
	{
		$map = array(
			'XFER'        => 'XFER',
			'DIRECTDEBIT' => 'DIRECTDEBIT',
			'DIRECTDEP'   => 'XFER',
			'CHECK'       => 'CHQ',
			'ATM'         => 'ATM',
			'POS'         => 'POS',
			'FEE'         => 'FEE',
			'SRVCHG'      => 'FEE',
			'INT'         => 'INT',
			'DIV'         => 'INT',
			'PAYMENT'     => 'PAYMENT',
			'DEBIT'       => 'DEBIT',
			'CREDIT'      => 'CREDIT',
		);
		return isset($map[$trntype]) ? $map[$trntype] : 'OTHER';
	}

	/**
	 * Map ISO 20022 BkTxCd to Dolibarr bank_import.record_type
	 *
	 * @param  string $bankTxCode ISO BkTxCd (Domn-Fmly-SubFmly)
	 * @param  string $cdtDbtInd  'CRDT' or 'DBIT'
	 * @return string             Normalized record type
	 */
	protected function mapCamtRecordType($bankTxCode, $cdtDbtInd)
	{
		if (stripos($bankTxCode, 'IDDT') !== false || stripos($bankTxCode, 'DDT') !== false) {
			return 'DIRECTDEBIT';
		}
		if (stripos($bankTxCode, 'ICDT') !== false || stripos($bankTxCode, 'RCDT') !== false) {
			return 'XFER';
		}
		if (stripos($bankTxCode, 'CCHQ') !== false || stripos($bankTxCode, 'ICHQ') !== false) {
			return 'CHQ';
		}
		if (stripos($bankTxCode, 'CCRD') !== false || stripos($bankTxCode, 'MCRD') !== false) {
			return 'POS';
		}
		if (stripos($bankTxCode, 'CHRG') !== false) {
			return 'FEE';
		}
		if (stripos($bankTxCode, 'INTR') !== false) {
			return 'INT';
		}
		return ($cdtDbtInd === 'DBIT') ? 'DEBIT' : 'CREDIT';
	}
}
