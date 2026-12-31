<?php
/* Copyright (C) 2004-2017 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2025 Anthony Damhet <a.damhet@progiseize.fr>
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
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 *  \defgroup   ezcompta     Module EzCompta
 *  \brief      Example of a module descriptor.
 *              Such a file must be copied into htdocs/ezcompta/core/modules directory.
 *  \file       htdocs/ezcompta/core/modules/modEzCompta.class.php
 *  \ingroup    ezcompta
 *  \brief      Description and activation file for module EzCompta
 */
include_once DOL_DOCUMENT_ROOT .'/core/modules/DolibarrModules.class.php';


/**
 *  Description and activation class for module EzCompta
 */
class ModEzCompta extends DolibarrModules
{
    /**
     * Constructor. Define names, constants, directories, boxes, permissions
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs,$conf;

        $this->db = $db;

        // Id for module (must be unique).
        // Use here a free id (See in Home -> System information -> Dolibarr for list of used modules id).
        $this->numero = 436354;
        // Key text used to identify module (for permissions, menus, etc...)
        $this->rights_class = 'ezcompta';

        // Family can be 'crm','financial','hr','projects','products','ecm','technic','interface','other'
        // It is used to group modules by family in module setup page
        $this->family = '';
        // Module position in the family
        $this->module_position = 999;
        // Gives the possibility to the module, to provide his own family info and position of this family (Overwrite $this->family and $this->module_position. Avoid this)
        $this->familyinfo = array('Eoxia' => array('position' => '01', 'label' => 'Eoxia'));

        // Module label (no space allowed), used if translation string 'ModuleXXXName' not found (where XXX is value of numeric property 'numero' of module)
        $this->name = preg_replace('/^mod/i','',get_class($this));
        // Module description, used if translation string 'ModuleXXXDesc' not found (where XXX is value of numeric property 'numero' of module)
        $this->description = 'Comptabilité simplifiée';
        $this->descriptionlong = "Comptabilité simplifiée";
        $this->editor_name = 'Eoxia';
        $this->editor_url = 'https://www.eoxia.com';

        // Possible values for version are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated' or a version string like 'x.y.z'
        $this->version = '23.0.1';
        // Key used in llx_const table to save module status enabled/disabled (where EZCOMPTA is value of property name of module in uppercase)
        $this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
        // Name of image file used for this module.
        // If file is in theme/yourtheme/img directory under name object_pictovalue.png, use this->picto='pictovalue'
        // If file is in module/img directory under name object_pictovalue.png, use this->picto='pictovalue@module'
        $this->picto = 'fa-book_fas_#681bb5';

        // Defined all module parts (triggers, login, substitutions, menus, css, etc...)
        // for default path (eg: /ezcompta/core/xxxxx) (0=disable, 1=enable)
        // for specific path of parts (eg: /ezcompta/core/modules/barcode)
        // for specific css file (eg: /ezcompta/css/ezcompta.css.php)
        //$this->module_parts = array(
        //                          'triggers' => 0,                                    // Set this to 1 if module has its own trigger directory (core/triggers)
        //                          'login' => 0,                                       // Set this to 1 if module has its own login method directory (core/login)
        //                          'substitutions' => 0,                               // Set this to 1 if module has its own substitution function file (core/substitutions)
        //                          'menus' => 0,                                       // Set this to 1 if module has its own menus handler directory (core/menus)
        //                          'theme' => 0,                                       // Set this to 1 if module has its own theme directory (theme)
        //                          'tpl' => 0,                                         // Set this to 1 if module overwrite template dir (core/tpl)
        //                          'barcode' => 0,                                     // Set this to 1 if module has its own barcode directory (core/modules/barcode)
        //                          'models' => 1,                                      // Set this to 1 if module has its own models directory (core/modules/xxx)
        //                          'css' => array('/ezcompta/css/ezcompta.css.php'),   // Set this to relative path of css file if module has its own css file
        //                          'js' => array('/ezcompta/js/ezcompta.js'),          // Set this to relative path of js file if module must load a js on all pages
        //                          'hooks' => array('hookcontext1','hookcontext2',...) // Set here all hooks context managed by module. You can also set hook context 'all'
        //                          'dir' => array('output' => 'othermodulename'),      // To force the default directories names
        //                          'workflow' => array('WORKFLOW_MODULE1_YOURACTIONTYPE_MODULE2'=>array('enabled'=>'! empty($conf->module1->enabled) && ! empty($conf->module2->enabled)', 'picto'=>'yourpicto@ezcompta')) // Set here all workflow context managed by module
        //                        );
        $this->module_parts = array(
            'triggers' => 1,
            'login' => 0,
            'substitutions' => 0,
            'menus' => 0,
            'theme' => 0,
            'tpl' => 0,
            'barcode' => 0,
            'models' => 1,
            'css' => array(),
            'js' => array(),
            'hooks' => array('category', 'categorycard', 'elementproperties'),
            'dir' => array(),
            'workflow' => array(),
        );

        // Data directories to create when module is enabled.
        // Example: this->dirs = array("/ezcompta/temp");
        $this->dirs = array();

        // Config pages. Put here list of php page, stored into ezcompta/admin directory, to use to setup module.
        $this->config_page_url = "setup.php@ezcompta";

        // Dependencies
        $this->hidden = false;          // A condition to hide module
        $this->depends = array();       // List of module class names as string that must be enabled if this module is enabled
        $this->requiredby = array();    // List of module ids to disable if this one is disabled
        $this->conflictwith = array();  // List of module class names as string this module is in conflict with
        $this->phpmin = array(7,4);                 // Minimum version of PHP required by module
        $this->need_dolibarr_version = array(23,0);  // Minimum version of Dolibarr required by module
        $this->max_dolibarr_version = array(24,0);  // Maximum version of Dolibarr supported by module
        $this->langfiles = array("ezcompta@ezcompta");

        // Constants
        // List of particular constants to add when module is enabled (key, 'chaine', value, desc, visible, 'current' or 'allentities', deleteonunactive)
        $r = 0;
        $this->const = array(
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_CREATE', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_MODIFY', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_VALIDATE', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_REOPEN', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_DELETE', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_ADDLINE', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_MODIFYLINE', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_DELETELINE', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_AUTOLINK', 'chaine', '1', '', 0, 'current', 0),
            $r++ => array('MAIN_AGENDA_ACTIONAUTO_EZCOMPTA_BANKRECORD_LOCK', 'chaine', '1', '', 0, 'current', 0),
        );

        // Array to add new pages in new tabs
        // Example: $this->tabs = array(
        // 'objecttype:+tabname1:Title1:mylangfile@ezcompta:$user->rights->ezcompta->read:/ezcompta/mynewtab1.php?id=__ID__',                      // To add a new tab identified by code tabname1
        // 'objecttype:+tabname2:SUBSTITUTION_Title2:mylangfile@ezcompta:$user->rights->othermodule->read:/ezcompta/mynewtab2.php?id=__ID__',      // To add another new tab identified by code tabname2. Label will be result of calling all substitution functions on 'Title2' key.
        //                              'objecttype:-tabname:NU:conditiontoremove');                                                                                            // To remove an existing tab identified by code tabname
        // where objecttype can be
        // 'categories_x'     to add a tab in category view (replace 'x' by type of category (0=product, 1=supplier, 2=customer, 3=member)
        // 'contact'          to add a tab in contact view
        // 'contract'         to add a tab in contract view
        // 'group'            to add a tab in group view
        // 'intervention'     to add a tab in intervention view
        // 'invoice'          to add a tab in customer invoice view
        // 'invoice_supplier' to add a tab in supplier invoice view
        // 'member'           to add a tab in fundation member view
        // 'opensurveypoll'   to add a tab in opensurvey poll view
        // 'order'            to add a tab in customer order view
        // 'order_supplier'   to add a tab in supplier order view
        // 'payment'          to add a tab in payment view
        // 'payment_supplier' to add a tab in supplier payment view
        // 'product'          to add a tab in product view
        // 'propal'           to add a tab in propal view
        // 'project'          to add a tab in project view
        // 'stock'            to add a tab in stock view
        // 'thirdparty'       to add a tab in third party view
        // 'user'             to add a tab in user view
        $this->tabs = array();

        if (! isset($conf->ezcompta) || ! isset($conf->ezcompta->enabled))
        {
            $conf->ezcompta=new stdClass();
            $conf->ezcompta->enabled=0;
        }

        // Dictionaries
        $this->dictionaries=array();
        /* Example:
        $this->dictionaries=array(
            'langs'=>'mylangfile@ezcompta',
            'tabname'=>array(MAIN_DB_PREFIX."table1",MAIN_DB_PREFIX."table2",MAIN_DB_PREFIX."table3"),      // List of tables we want to see into dictonnary editor
            'tablib'=>array("Table1","Table2","Table3"),                                                    // Label of tables
            'tabsql'=>array('SELECT f.rowid as rowid, f.code, f.label, f.active FROM '.MAIN_DB_PREFIX.'table1 as f','SELECT f.rowid as rowid, f.code, f.label, f.active FROM '.MAIN_DB_PREFIX.'table2 as f','SELECT f.rowid as rowid, f.code, f.label, f.active FROM '.MAIN_DB_PREFIX.'table3 as f'),   // Request to select fields
            'tabsqlsort'=>array("label ASC","label ASC","label ASC"),                                                                                   // Sort order
            'tabfield'=>array("code,label","code,label","code,label"),                                                                                  // List of fields (result of select to show dictionary)
            'tabfieldvalue'=>array("code,label","code,label","code,label"),                                                                             // List of fields (list of fields to edit a record)
            'tabfieldinsert'=>array("code,label","code,label","code,label"),                                                                            // List of fields (list of fields for insert)
            'tabrowid'=>array("rowid","rowid","rowid"),                                                                                                 // Name of columns with primary key (try to always name it 'rowid')
            'tabcond'=>array($conf->ezcompta->enabled,$conf->ezcompta->enabled,$conf->ezcompta->enabled)                                                // Condition to show each dictionary
        );
        */

        // Boxes
        // Add here list of php file(s) stored in core/boxes that contains class to show a box.
        $this->boxes = array();

        // List of boxes
        // Example:
        //$this->boxes=array(
        //    0=>array('file'=>'myboxa.php@ezcompta','note'=>'','enabledbydefaulton'=>'Home'),
        //    1=>array('file'=>'myboxb.php@ezcompta','note'=>''),
        //    2=>array('file'=>'myboxc.php@ezcompta','note'=>'')
        //);

        // Cronjobs
        $this->cronjobs = array();          // List of cron jobs entries to add
        // Example: $this->cronjobs=array(0=>array('label'=>'My label', 'jobtype'=>'method', 'class'=>'/dir/class/file.class.php', 'objectname'=>'MyClass', 'method'=>'myMethod', 'parameters'=>'', 'comment'=>'Comment', 'frequency'=>2, 'unitfrequency'=>3600, 'test'=>true),
        //                                1=>array('label'=>'My label', 'jobtype'=>'command', 'command'=>'', 'parameters'=>'', 'comment'=>'Comment', 'frequency'=>1, 'unitfrequency'=>3600*24, 'test'=>true)
        // );

        $this->cronjobs = array();

        // Permissions
        $this->rights = array();        // Permission array used by this module
        $r=0;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaReadBankRecordRights';
        $this->rights[$r][2] = 'r';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'bankrecord';
        $this->rights[$r][5] = 'read';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaWriteBankRecordRights';
        $this->rights[$r][2] = 'w';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'bankrecord';
        $this->rights[$r][5] = 'write';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaDeleteBankRecordRights';
        $this->rights[$r][2] = 'd';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'bankrecord';
        $this->rights[$r][5] = 'delete';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaReadAccountingRights';
        $this->rights[$r][2] = 'r';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'read';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaWriteAccountingRights';
        $this->rights[$r][2] = 'w';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'write';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaValidateBankRecordRights';
        $this->rights[$r][2] = 'w';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'bankrecord';
        $this->rights[$r][5] = 'validate';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaTransferBankRecordsRights';
        $this->rights[$r][2] = 'w';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'transfer';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaReadReportRights';
        $this->rights[$r][2] = 'r';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'report';
        $this->rights[$r][5] = 'read';
        $r++;

        $this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1);
        $this->rights[$r][1] = 'EzComptaLockBankRecordRights';
        $this->rights[$r][2] = 'w';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'bankrecord';
        $this->rights[$r][5] = 'lock';
        $r++;

        // Main menu entries
        $this->menu = array();          // List of menus to add
        $r=0;

        $this->menu[$r++]=array(
            'fk_menu'=>'fk_mainmenu=accountancy',
            'type'=>'left',
            'titre'=> (string) $langs->trans('EzCompta'),
            'mainmenu'=>'accountancy',
            'leftmenu'=>'ezcompta',
            'url'=> '/ezcompta/ezcompta_index.php',
            'langs'=>'ezcompta@ezcompta',
            'position'=> 1000 + $r,
            'enabled' => 'isModEnabled("ezcompta")',
            'perms' => '$user->hasRight("ezcompta", "read") || $user->hasRight("ezcompta", "report", "read") || $user->hasRight("ezcompta", "transfer")',
            'target'=>'',
            'user'=>0,
            'prefix' => '<span class="fas fa-book paddingright pictofixedwidth" style="color: #681bb5;"></span> '
        );

		$this->menu[$r++]=array(
			'fk_menu'=>'fk_mainmenu=accountancy,fk_leftmenu=ezcompta',
			'type'=>'left',
			'titre'=> (string) $langs->trans('EzCompta'),
			'mainmenu'=>'accountancy',
			'leftmenu'=>'ezcompta_account',
			'url'=> '/ezcompta/ezcompta_account_treeview.php',
			'langs'=>'ezcompta@ezcompta',
			'position'=> 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "read")',
			'target'=>'',
			'user'=>0,
			'prefix' => '<span class="fas fa-book paddingright pictofixedwidth" style="color: #681bb5;"></span> '
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta',
			'type' => 'left',
			'titre' => 'Rapport E/S bank',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_report_in_out',
			'url' => '/ezcompta/report_in_out.php',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "report", "read")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta',
			'type' => 'left',
			'titre' => 'ReconciliationControlMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_reconciliation_control',
			'url' => '/ezcompta/bankstatement_control.php',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
		);

		// Standard Dolibarr menu tree for Bank Statements (bold root + New / List (+ subfilters) / Import / Categories)
		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy',
			'type' => 'left',
			'titre' => 'BankStatementsMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankstatement',
			'url' => '/ezcompta/bankstatement_dashboard.php',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
			'prefix' => '<span class="fas fa-file-invoice-dollar paddingright pictofixedwidth" style="color: #681bb5;"></span> '
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankstatement',
			'type' => 'left',
			'titre' => 'NewBankStatementMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankstatement_new',
			'url' => '/ezcompta/bankstatement_card.php?action=create',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "write")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankstatement',
			'type' => 'left',
			'titre' => 'List',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankstatement_list',
			'url' => '/ezcompta/bankstatement_list.php',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankstatement_list',
			'type' => 'left',
			'titre' => 'BankStatementsDraftMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankstatement_list_draft',
			'url' => '/ezcompta/bankstatement_list.php?search_status=0',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankstatement_list',
			'type' => 'left',
			'titre' => 'BankStatementsValidatedMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankstatement_list_valid',
			'url' => '/ezcompta/bankstatement_list.php?search_status=1',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankstatement_list',
			'type' => 'left',
			'titre' => 'BankStatementsLockedMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankstatement_list_locked',
			'url' => '/ezcompta/bankstatement_list.php?search_status=3',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankstatement',
			'type' => 'left',
			'titre' => 'Categories',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankstatement_cat',
			'url' => '/categories/categorie_list.php?leftmenu=cat&type=bankrecord',
			'langs' => 'categories',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("category") && isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("categorie", "lire")',
			'target' => '',
			'user' => 0,
		);

		// Standard Dolibarr menu tree for Bank Imports
		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy',
			'type' => 'left',
			'titre' => 'BankImportMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankimport',
			'url' => '/ezcompta/bankstatement_import.php?mode=list',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
			'prefix' => '<span class="fas fa-file-import paddingright pictofixedwidth" style="color: #681bb5;"></span> '
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankimport',
			'type' => 'left',
			'titre' => 'NewBankImportLinesMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankimport_upload',
			'url' => '/ezcompta/bankstatement_import.php?mode=upload',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "write")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankimport',
			'type' => 'left',
			'titre' => 'BankImportListMenu',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankimport_list',
			'url' => '/ezcompta/bankstatement_import.php?mode=list',
			'langs' => 'ezcompta@ezcompta',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("ezcompta", "bankrecord", "read")',
			'target' => '',
			'user' => 0,
		);

		$this->menu[$r++]=array(
			'fk_menu' => 'fk_mainmenu=accountancy,fk_leftmenu=ezcompta_bankimport',
			'type' => 'left',
			'titre' => 'Categories',
			'mainmenu' => 'accountancy',
			'leftmenu' => 'ezcompta_bankimport_cat',
			'url' => '/categories/categorie_list.php?leftmenu=cat&type=bankimport',
			'langs' => 'categories',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("category") && isModEnabled("ezcompta")',
			'perms' => '$user->hasRight("categorie", "lire")',
			'target' => '',
			'user' => 0,
		);

        // Exports
        $r=0;

        // Example:
        // $this->export_code[$r]=$this->rights_class.'_'.$r;
        // $this->export_label[$r]='EzCompta';  // Translation key (used only if key ExportDataset_xxx_z not found)
        // $this->export_enabled[$r]='1';                               // Condition to show export in list (ie: '$user->id==3'). Set to 1 to always show when module is enabled.
        // $this->export_icon[$r]='generic:EzCompta';                   // Put here code of icon then string for translation key of module name
        // $this->export_permission[$r]=array(array("ezcompta","level1","level2"));
        // $this->export_fields_array[$r]=array('s.rowid'=>"IdCompany",'s.nom'=>'CompanyName','s.address'=>'Address','s.zip'=>'Zip','s.town'=>'Town','s.fk_pays'=>'Country','s.phone'=>'Phone','s.siren'=>'ProfId1','s.siret'=>'ProfId2','s.ape'=>'ProfId3','s.idprof4'=>'ProfId4','s.code_compta'=>'CustomerAccountancyCode','s.code_compta_fournisseur'=>'SupplierAccountancyCode','f.rowid'=>"InvoiceId",'f.facnumber'=>"InvoiceRef",'f.datec'=>"InvoiceDateCreation",'f.datef'=>"DateInvoice",'f.total'=>"TotalHT",'f.total_ttc'=>"TotalTTC",'f.tva'=>"TotalVAT",'f.paye'=>"InvoicePaid",'f.fk_statut'=>'InvoiceStatus','f.note'=>"InvoiceNote",'fd.rowid'=>'LineId','fd.description'=>"LineDescription",'fd.price'=>"LineUnitPrice",'fd.tva_tx'=>"LineVATRate",'fd.qty'=>"LineQty",'fd.total_ht'=>"LineTotalHT",'fd.total_tva'=>"LineTotalTVA",'fd.total_ttc'=>"LineTotalTTC",'fd.date_start'=>"DateStart",'fd.date_end'=>"DateEnd",'fd.fk_product'=>'ProductId','p.ref'=>'ProductRef');
        // $this->export_TypeFields_array[$r]=array('t.date'=>'Date', 't.qte'=>'Numeric', 't.poids'=>'Numeric', 't.fad'=>'Numeric', 't.paq'=>'Numeric', 't.stockage'=>'Numeric', 't.fadparliv'=>'Numeric', 't.livau100'=>'Numeric', 't.forfait'=>'Numeric', 's.nom'=>'Text','s.address'=>'Text','s.zip'=>'Text','s.town'=>'Text','c.code'=>'Text','s.phone'=>'Text','s.siren'=>'Text','s.siret'=>'Text','s.ape'=>'Text','s.idprof4'=>'Text','s.code_compta'=>'Text','s.code_compta_fournisseur'=>'Text','s.tva_intra'=>'Text','f.facnumber'=>"Text",'f.datec'=>"Date",'f.datef'=>"Date",'f.date_lim_reglement'=>"Date",'f.total'=>"Numeric",'f.total_ttc'=>"Numeric",'f.tva'=>"Numeric",'f.paye'=>"Boolean",'f.fk_statut'=>'Status','f.note_private'=>"Text",'f.note_public'=>"Text",'fd.description'=>"Text",'fd.subprice'=>"Numeric",'fd.tva_tx'=>"Numeric",'fd.qty'=>"Numeric",'fd.total_ht'=>"Numeric",'fd.total_tva'=>"Numeric",'fd.total_ttc'=>"Numeric",'fd.date_start'=>"Date",'fd.date_end'=>"Date",'fd.special_code'=>'Numeric','fd.product_type'=>"Numeric",'fd.fk_product'=>'List:product:label','p.ref'=>'Text','p.label'=>'Text','p.accountancy_code_sell'=>'Text');
        // $this->export_entities_array[$r]=array('s.rowid'=>"company",'s.nom'=>'company','s.address'=>'company','s.zip'=>'company','s.town'=>'company','s.fk_pays'=>'company','s.phone'=>'company','s.siren'=>'company','s.siret'=>'company','s.ape'=>'company','s.idprof4'=>'company','s.code_compta'=>'company','s.code_compta_fournisseur'=>'company','f.rowid'=>"invoice",'f.facnumber'=>"invoice",'f.datec'=>"invoice",'f.datef'=>"invoice",'f.total'=>"invoice",'f.total_ttc'=>"invoice",'f.tva'=>"invoice",'f.paye'=>"invoice",'f.fk_statut'=>'invoice','f.note'=>"invoice",'fd.rowid'=>'invoice_line','fd.description'=>"invoice_line",'fd.price'=>"invoice_line",'fd.total_ht'=>"invoice_line",'fd.total_tva'=>"invoice_line",'fd.total_ttc'=>"invoice_line",'fd.tva_tx'=>"invoice_line",'fd.qty'=>"invoice_line",'fd.date_start'=>"invoice_line",'fd.date_end'=>"invoice_line",'fd.fk_product'=>'product','p.ref'=>'product');
        // $this->export_dependencies_array[$r]=array('invoice_line'=>'fd.rowid','product'=>'fd.rowid'); // To add unique key if we ask a field of a child to avoid the DISTINCT to discard them
        // $this->export_sql_start[$r]='SELECT DISTINCT ';
        // $this->export_sql_end[$r]  =' FROM ('.MAIN_DB_PREFIX.'facture as f, '.MAIN_DB_PREFIX.'facturedet as fd, '.MAIN_DB_PREFIX.'societe as s)';
        // $this->export_sql_end[$r] .=' LEFT JOIN '.MAIN_DB_PREFIX.'product as p on (fd.fk_product = p.rowid)';
        // $this->export_sql_end[$r] .=' WHERE f.fk_soc = s.rowid AND f.rowid = fd.fk_facture';
        // $this->export_sql_order[$r] .=' ORDER BY s.nom';
        // $r++;

        // Imports
        $r=0;
    }

    /**
     *      Function called when module is enabled.
     *      The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
     *      It also creates data directories
     *
     *      @param      string  $options    Options when enabling module ('', 'noboxes')
     *      @return     int                 1 if OK, 0 if KO
     */
    public function init($options='')
    {
        global $conf, $langs, $user;

        $this->_load_tables('/ezcompta/sql/');

        $actionTriggers = array(
            array('EZCOMPTA_BANKRECORD_CREATE',     "Création d'un relevé bancaire (EzCompta)",                'Executed when a bank statement is created in EzCompta',        43635401),
            array('EZCOMPTA_BANKRECORD_MODIFY',     "Modification d'un relevé bancaire (EzCompta)",            'Executed when a bank statement is updated in EzCompta',        43635402),
            array('EZCOMPTA_BANKRECORD_VALIDATE',   "Validation d'un relevé bancaire (EzCompta)",              'Executed when a bank statement is validated in EzCompta',      43635403),
            array('EZCOMPTA_BANKRECORD_REOPEN',     "Réouverture d'un relevé bancaire (EzCompta)",             'Executed when a bank statement is reopened in EzCompta',       43635404),
            array('EZCOMPTA_BANKRECORD_DELETE',     "Suppression d'un relevé bancaire (EzCompta)",             'Executed when a bank statement is deleted in EzCompta',        43635405),
            array('EZCOMPTA_BANKRECORD_ADDLINE',    "Ajout d'une ligne de relevé bancaire (EzCompta)",         'Executed when a line is added to a bank statement',            43635406),
            array('EZCOMPTA_BANKRECORD_DELETELINE', "Suppression d'une ligne de relevé bancaire (EzCompta)",   'Executed when a line is deleted/detached from a statement',    43635407),
            array('EZCOMPTA_BANKRECORD_AUTOLINK',   "Rattachement des lignes importées au relevé (EzCompta)",  'Executed when imported lines are linked to a bank statement',  43635408),
            array('EZCOMPTA_BANKRECORD_LOCK',       "Verrouillage définitif d'un relevé bancaire (EzCompta)",   'Executed when a bank statement is permanently locked',         43635409),
            array('EZCOMPTA_BANKRECORD_MODIFYLINE', "Modification d'une ligne de relevé bancaire (EzCompta)",  'Executed when a bank statement line is updated in EzCompta',   43635410),
        );

        $sql = array();
        foreach ($actionTriggers as $trig) {
            $sql[] = "INSERT IGNORE INTO ".MAIN_DB_PREFIX."c_action_trigger (code, label, description, elementtype, rang)"
                ." VALUES ('".$this->db->escape($trig[0])."', '".$this->db->escape($trig[1])."', '".$this->db->escape($trig[2])."', 'bankrecord@ezcompta', ".((int) $trig[3]).")";
        }
        return $this->_init($sql, $options);
    }

    /**
     * Function called when module is disabled.
     * Remove from database constants, boxes and permissions from Dolibarr database.
     * Data directories are not deleted
     *
     * @param      string   $options    Options when enabling module ('', 'noboxes')
     * @return     int              1 if OK, 0 if KO
     */
    public function remove($options = '')
    {
        $sql = array();
        return $this->_remove($sql, $options);
    }

}
