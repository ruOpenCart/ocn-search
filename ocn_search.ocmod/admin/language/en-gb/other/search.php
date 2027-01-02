<?php
$_['text_discard_title'] = 'Discard changes?';
$_['text_discard_message'] = 'Unsaved search settings will be lost.';
$_['button_discard_close'] = 'Close';
$_['button_keep_editing'] = 'Keep editing';
$_['button_discard'] = 'Discard changes';
$_['tab_miss_report'] = 'No results';
$_['entry_miss_report'] = 'Collect searches with no results';
$_['help_miss_report'] = 'Off by default. Search terms may contain personal data. The report stores the query, language, day and count. It does not store identity or IP addresses. Uninstalling Search deletes the report.';
$_['text_report_period'] = 'Top 100 queries per language over the last 30 days (UTC). Only searches on the first results page without category or description filters count. Case and extra spaces are ignored.';
$_['text_report_disabled'] = 'Enable collection in Settings and save to start the report.';
$_['help_report_synonym'] = 'Add synonym places the query in its language dictionary. Enter the matching term and save the settings.';
$_['text_report_empty'] = 'No queries in this period.';
$_['column_report_query'] = 'Query';
$_['column_report_hits'] = 'Count';
$_['column_report_action'] = 'Action';
$_['button_report_synonym'] = 'Add synonym';
$_['error_report_storage'] = 'Could not create report storage. Check database permissions and try again.';
$_['text_synonyms'] = 'Synonym dictionaries';
$_['entry_synonyms_ru'] = 'Russian (ru-ru)';
$_['entry_synonyms_en'] = 'English (en-gb)';
$_['example_synonyms_ru'] = 'ИБП | бесперебойник';
$_['example_synonyms_en'] = 'flash drive | USB stick';
$_['help_synonyms'] = 'One group per line. Separate 2 to 5 equivalent words or phrases with |. A group applies when the entire query matches a term. Results matching the original query appear first.';
$_['error_dictionary'] = '%s: use up to 100 groups, 2 to 5 unique terms per line, 2 to 128 characters per term and up to %d bytes in total. Use each term in only one group.';
// Heading
$_['heading_title']      = 'OCN: Search';

// Text
$_['text_extension']     = 'Extensions';
$_['text_edit']          = 'Edit OCN: Search';
$_['text_success']       = 'OCN: Search settings saved.';
$_['text_ocn_menu']      = 'Search';
$_['text_about']         = 'Suggestions for products, categories and brands under the search field in the header and on the results page. The results page also matches the code from Product data > Identifiers (SKU and other codes), puts exact matches first and fixes the keyboard layout and one typo. Works with the standard OpenCart theme and with AI Simple, without jQuery.';

// Entry
$_['entry_status']       = 'Search enabled';
$_['entry_suggest']      = 'Suggestions while typing';
$_['entry_history']      = 'Recent searches';
$_['entry_limit']        = 'Products in suggestions';

// Help
$_['help_status']        = 'When off, the results page uses the standard OpenCart search and no suggestions are shown.';
$_['help_suggest']       = 'Show matching products, categories and brands under the search field while the customer types. The smart search on the results page does not depend on this setting.';
$_['help_history']       = 'Show the last five searches of the customer when the field is empty. They are stored in the customer\'s browser only.';
$_['help_limit']         = 'How many products suggestions show, from 1 to 10. Categories and brands: up to three. The limit does not apply to the results page.';

// Tab and button
$_['tab_general']        = 'Settings';
$_['tab_version']        = 'Version';
$_['button_save']        = 'Save';
$_['button_save_close']  = 'Save and close';
$_['button_cancel']      = 'Back';

// Error
$_['error_permission']   = 'You do not have permission to change OCN: Search.';
$_['error_range']        = 'Enter a whole number from %d to %d.';
$_['error_request']      = 'The request failed. Reload the page and try again.';
$_['error_restore']      = 'The copy has values outside the allowed range and cannot be restored.';
