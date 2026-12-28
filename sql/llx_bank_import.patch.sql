-- ===================================================================
-- Copyright (C) 2024 Laurent Destailleur  <eldy@users.sourceforge.net>
-- Copyright (C) 2026 Laurent MAGNIN       <laurent.magnin@evarisk.com>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program. If not, see <https://www.gnu.org/licenses/>.
--
-- ===================================================================

-- Table patch for llx_bank_import aligned with Dolibarr PR #42993 (v25)
-- Stores both imported statement lines (fk_bank_record_import) and official PDF statement lines (fk_bank_record_statement).

CREATE TABLE IF NOT EXISTS llx_bank_import
(
  rowid                     integer         AUTO_INCREMENT PRIMARY KEY,
  fk_bank_record_import     integer         NULL,                   -- imported statement (llx_bank_record) the line comes from
  fk_bank_record_statement  integer         NULL,                   -- statement (llx_bank_record) the line has been reconciled into
  id_account                integer         NOT NULL,               -- bank account ID in Dolibarr
  fitid                     varchar(255)    NULL,                   -- OFX Financial Institution Transaction ID "FITID"
  record_type               varchar(64)     NULL,                   -- OFX Type of transaction: DIRECTDEBIT, XFER, OTHER or code/type of operation
  label                     varchar(255)    NOT NULL,               -- label of operation
  record_type_origin        varchar(255)    NULL,                   -- operation code/type origin
  label_origin              varchar(255)    NULL,                   -- label of operation origin
  comment                   text            NULL,                   -- Comment/Motif
  note                      text            NULL,                   -- Notes like "References"
  end_to_end_id             varchar(64)     NULL,                   -- ISO 20022 EndToEndId
  acct_svcr_ref             varchar(64)     NULL,                   -- ISO 20022 AcctSvcrRef, reference of the transaction given by the bank
  mandate_id                varchar(64)     NULL,                   -- ISO 20022 MndtId, SEPA direct debit mandate
  check_number              varchar(32)     NULL,                   -- ISO 20022 ChqNb
  counterparty_name         varchar(255)    NULL,                   -- ISO 20022 Dbtr/Nm or Cdtr/Nm
  counterparty_iban         varchar(34)     NULL,
  counterparty_bic          varchar(11)     NULL,
  remittance_structured     varchar(140)    NULL,                   -- ISO 20022 Strd, structured creditor reference (RF ISO 11649)
  bank_tx_code              varchar(16)     NULL,                   -- ISO 20022 bank transaction code (ex: PMNT-ICDT-ESCT)
  proprietary_code          varchar(32)     NULL,                   -- national or proprietary operation code (ex: CFONB)
  bdate                     date            NULL,                   -- date operation
  vdate                     date            NULL,                   -- date value
  date_scraped              datetime        NULL,                   -- date discarded
  original_amount           double(24,8)    NULL,                   -- OFX amount
  original_currency         varchar(255)    NULL,                   -- OFX Currency
  amount_debit              double(24,8)    NOT NULL,               -- money spent
  amount_credit             double(24,8)    NOT NULL,               -- money received
  balance                   double(24,8)    NULL,                   -- running balance printed on the statement line
  charges_amount            double(24,8)    NULL,                   -- charges and fees of the line (ISO 20022 Chrgs/Amt)
  deleted_date              datetime        NULL,                   -- to flag this record as deleted
  fk_duplicate_of           integer         NULL,                   -- to flag this record as a duplicate of another one
  fk_soc                    integer         NULL,                   -- thirdparty recognized for the line
  fk_bank                   integer         NULL,                   -- main bank entry (llx_bank) made from the line
  status                    smallint        NOT NULL,               -- 0=just imported (to process), 1=recorded, 2=excluded
  datec                     datetime        NOT NULL,               -- date creation
  tms                       timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_author            integer         NOT NULL,               -- user who created the record
  fk_user_modif             integer,                                -- user who modified the record
  import_key                varchar(14),                            -- import key
  datas                     text            NULL                    -- full record/line coming from source (NULL for a line entered from a PDF statement)
) ENGINE=innodb;

ALTER TABLE llx_bank_import ADD COLUMN fk_bank_record_import integer NULL AFTER rowid;
ALTER TABLE llx_bank_import ADD COLUMN fk_bank_record_statement integer NULL AFTER fk_bank_record_import;
ALTER TABLE llx_bank_import ADD COLUMN end_to_end_id varchar(64) NULL AFTER note;
ALTER TABLE llx_bank_import ADD COLUMN acct_svcr_ref varchar(64) NULL AFTER end_to_end_id;
ALTER TABLE llx_bank_import ADD COLUMN mandate_id varchar(64) NULL AFTER acct_svcr_ref;
ALTER TABLE llx_bank_import ADD COLUMN check_number varchar(32) NULL AFTER mandate_id;
ALTER TABLE llx_bank_import ADD COLUMN counterparty_name varchar(255) NULL AFTER check_number;
ALTER TABLE llx_bank_import ADD COLUMN counterparty_iban varchar(34) NULL AFTER counterparty_name;
ALTER TABLE llx_bank_import ADD COLUMN counterparty_bic varchar(11) NULL AFTER counterparty_iban;
ALTER TABLE llx_bank_import ADD COLUMN remittance_structured varchar(140) NULL AFTER counterparty_bic;
ALTER TABLE llx_bank_import ADD COLUMN bank_tx_code varchar(16) NULL AFTER remittance_structured;
ALTER TABLE llx_bank_import ADD COLUMN proprietary_code varchar(32) NULL AFTER bank_tx_code;
ALTER TABLE llx_bank_import ADD COLUMN balance double(24,8) NULL AFTER amount_credit;
ALTER TABLE llx_bank_import ADD COLUMN charges_amount double(24,8) NULL AFTER balance;
ALTER TABLE llx_bank_import ADD COLUMN fk_soc integer NULL AFTER fk_duplicate_of;
ALTER TABLE llx_bank_import ADD COLUMN fk_bank integer NULL AFTER fk_soc;

ALTER TABLE llx_bank_import MODIFY COLUMN record_type_origin varchar(255) NULL;
ALTER TABLE llx_bank_import MODIFY COLUMN label_origin varchar(255) NULL;
ALTER TABLE llx_bank_import MODIFY COLUMN datas text NULL;
