<?php
/**
*
* This file is part of the phpBB Forum Software package.
*
* @copyright (c) phpBB Limited <https://www.phpbb.com>
* @license GNU General Public License, version 2 (GPL-2.0)
*
* For full copyright and license information, please see
* the docs/CREDITS.txt file.
*
*/

/**
* @ignore
*/
if (!defined('IN_PHPBB'))
{
	exit;
}

/**
* Header for acp pages
*
* @param string	$page_title		Page title
* @param bool	$send_headers	Whether headers should be sent by adm_page_header()
*
* @return array<string, string>
*/
function adm_page_header($page_title, $send_headers = true)
{
	global $SID, $_SID, $phpbb_container;

	/** @var \phpbb\controller\helper $controller_helper */
	$controller_helper = $phpbb_container->get('controller.helper');

	$container_exception = $phpbb_container->hasParameter('container_exception')
		? $phpbb_container->getParameter('container_exception')
		: false;

	return $controller_helper->display_adm_header(
		(string) $page_title,
		(bool) $send_headers,
		(string) ($SID ?? ''),
		(string) ($_SID ?? ''),
		$container_exception
	);
}

/**
* Page footer for acp pages
*
* @param bool	$copyright_html		Whether copyright HTML should be displayed
* @param bool	$display_template	Whether to display the body template
* @param bool	$exit_handler		Whether to call exit_handler()
*/
function adm_page_footer($copyright_html = true, $display_template = true, $exit_handler = true)
{
	global $template, $phpbb_container, $phpbb_dispatcher;

	/** @var \phpbb\controller\helper $controller_helper */
	$controller_helper = $phpbb_container->get('controller.helper');

	// A listener can set this variable to `true` when it overrides this function
	$adm_page_footer_override = false;

	/**
	* Execute code and/or overwrite adm_page_footer()
	*
	* @event core.adm_page_footer
	* @var	bool	copyright_html			Shall we display the copyright?
	* @var	bool	adm_page_footer_override	Shall we return instead of
	*									running the rest of adm_page_footer()
	* @since 3.1.0-a1
	*/
	$vars = array('copyright_html', 'adm_page_footer_override');
	extract($phpbb_dispatcher->trigger_event('core.adm_page_footer', compact($vars)));

	if ($adm_page_footer_override)
	{
		return;
	}

	$controller_helper->display_adm_footer((bool) $copyright_html);

	if ($display_template)
	{
		$template->display('body');
	}

	if ($exit_handler)
	{
		garbage_collection();
		exit_handler();
	}
}

/**
* Generate back link for acp pages
*/
function adm_back_link($u_action)
{
	global $language;
	return '<br /><br /><a href="' . $u_action . '">&laquo; ' . $language->lang('BACK_TO_PREV') . '</a>';
}

/**
 * Build select field options in acp pages
 *
 * @param array				$options_ary Configuration options data
 * @param int|string|bool	$option_default	Configuration option selected value
 *
 * @return array
 */
function build_select(array $options_ary, bool|int|string $option_default = false): array
{
	global $language;

	$options = [];
	foreach ($options_ary as $value => $title)
	{
		$options[] = [
			'value'	=> $value,
			'selected'	=> $option_default !== false && $value == $option_default,
			'label'	=> $language->lang($title),
		];
	}

	return $options;
}

/**
 * Build radio fields in acp pages
 *
 * @param int|string	$value	Configuration option value
 * @param string		$key	Configuration option key name
 * @param array			$options Configuration options data
 * 							representing array of [values => language_keys]
 *
 * @return array
 */
function phpbb_build_radio(int|string $value, string $key, array $options): array
{
	global $language;

	$buttons = [];
	foreach ($options as $val => $title)
	{
		$buttons[] = [
			'type'		=> 'radio',
			'value'		=> $val,
			'name'		=> 'config[' . $key . ']',
			'checked'	=> $val == $value,
			'label'		=> $language->lang($title),
		];
	}

	return [
		'buttons' => $buttons,
	];
}

/**
 * Build configuration data arrays or templates for configuration settings
 *
 * @param array			$tpl_type			Configuration setting type data
 * @param string		$key				Configuration option name
 * @param array|object	$new_ary			Updated configuration data
 * @param string		$config_key			Configuration option name
 * @param array			$vars				Configuration setting data
 * @param object|null	$module_instance	Optional module instance for 'method' callbacks
 *
 * @return array|string
 */
function phpbb_build_cfg_template(array $tpl_type, string $key, array|object &$new_ary, string $config_key, array $vars, object|null $module_instance = null): array|string
{
	global $language, $phpbb_dispatcher;

	$tpl = [];
	$name = 'config[' . $config_key . ']';

	// Make sure there is no notice printed out for non-existent config options (we simply set them)
	if (!isset($new_ary[$config_key]))
	{
		$new_ary[$config_key] = '';
	}

	switch ($tpl_type[0])
	{
		case 'password':
			if ($new_ary[$config_key] !== '')
			{
				// replace passwords with asterixes
				$new_ary[$config_key] = '********';
			}
			// no break

		case 'text':
		case 'url':
		case 'email':
		case 'tel':
		case 'search':
			// maxlength and size are only valid for these types and will be
			// ignored for other input types.
			$size = (int) $tpl_type[1];
			$maxlength = (int) $tpl_type[2];

			$tpl = [
				'tag'		=> 'input',
				'id'		=> $key,
				'type'		=> $tpl_type[0],
				'name'		=> $name,
				'size'		=> $size ?: '',
				'maxlength'	=> $maxlength ?: 255,
				'value'		=> $new_ary[$config_key],
			];
		break;

		case 'color':
		case 'datetime':
		case 'datetime-local':
		case 'month':
		case 'week':
			$tpl = [
				'tag'		=> 'input',
				'id'		=> $key,
				'type'		=> $tpl_type[0],
				'name'		=> $name,
				'value'		=> $new_ary[$config_key],
			];
		break;

		case 'date':
		case 'time':
		case 'number':
		case 'range':
			$min = isset($tpl_type[1]) ? (int) $tpl_type[1] : false;
			$max = isset($tpl_type[2]) ? (int) $tpl_type[2] : false;

			$tpl = [
				'tag'		=> 'input',
				'id'		=> $key,
				'type'		=> $tpl_type[0],
				'name'		=> $name,
				'min'		=> $min !== false ? $min : '',
				'max'		=> $max !== false ? $max : '',
				'value'		=> $new_ary[$config_key],
			];
		break;

		case 'dimension':
			$min = isset($tpl_type[1]) ? (int) $tpl_type[1] : false;
			$max = isset($tpl_type[2]) ? (int) $tpl_type[2] : false;

			$tpl = [
				'tag'		=> 'dimension',
				'width' => [
					'id'		=> $key,
					'type'		=> 'number',
					'name'		=> 'config[' . $config_key . '_width]',
					'min'		=> $min !== false ? $min : '',
					'max'		=> $max !== false ? $max : '',
					'value'		=> $new_ary[$config_key . '_width'],
				],
				'height' => [
					'type'		=> 'number',
					'name'		=> 'config[' . $config_key . '_height]',
					'min'		=> $min !== false ? $min : '',
					'max'		=> $max !== false ? $max : '',
					'value'		=> $new_ary[$config_key . '_height'],
				],
			];
		break;

		case 'textarea':
			$tpl = [
				'tag'		=> 'textarea',
				'id'		=> $key,
				'name'		=> $name,
				'rows'		=> (int) $tpl_type[1],
				'cols'		=> (int) $tpl_type[2],
				'content'	=> $new_ary[$config_key],
			];
		break;

		case 'radio':
			if (!isset($vars['method']) && !isset($vars['function']))
			{
				if (in_array($tpl_type[1], ['yes_no', 'enabled_disabled']))
				{
					$options = array_reverse(explode('_', strtoupper($tpl_type[1])));
					krsort($options);
					$tpl_type = array_merge ($tpl_type, phpbb_build_radio($new_ary[$config_key], $config_key, $options));
				}
			}
		case 'button':
		case 'select':
		case 'custom':
			$args = [];
			$call = $vars['function'] ?? (!empty($vars['method']) && $module_instance !== null ? [$module_instance, $vars['method']] : false);

			if ($call)
			{
				if (isset($vars['params']))
				{
					foreach ($vars['params'] as $value)
					{
						switch ($value)
						{
							case '{CONFIG_VALUE}':
								$value = $new_ary[$config_key];
							break;

							case '{KEY}':
								$value = $config_key;
							break;
						}

						$args[] = $value;
					}
				}
				else
				{
					$args = array($new_ary[$config_key], $config_key);
				}
			}

			$return = $call ? call_user_func_array($call, $args) : [];

			if (in_array($tpl_type[0], ['select', 'radio', 'button']))
			{
				$tpl_type = array_merge($tpl_type, $return);

				if ($tpl_type[0] == 'select')
				{
					$tpl = [
						'tag'			=> 'select',
						'class'			=> $tpl_type['class'] ?? false,
						'id'			=> $key,
						'data'			=> $tpl_type['data'] ?? [],
						'name'			=> $name,
						'toggleable'	=> !empty($tpl_type[2]) || !empty($tpl_type['toggleable']),
						'options'		=> $tpl_type['options'] ?? [],
						'group_only'	=> $tpl_type['group_only'] ?? false,
						'size'			=> $tpl_type[1] ?? $tpl_type['size'] ?? 1,
						'multiple'		=> $tpl_type['multiple'] ?? false,
					];
				}
				else if ($tpl_type[0] == 'radio')
				{
					// Only assign id to the one (1st) radio button in the list
					$buttons = (isset($tpl_type['buttons']) && is_array($tpl_type['buttons'])) ? $tpl_type['buttons'] : [];
					$id_assigned = false;
					foreach ($buttons as $i => $button)
					{
						if (!$id_assigned)
						{
							$buttons[$i]['id'] = $key;
							$id_assigned = true;
						}
					}

					$tpl = [
						'tag'		=> 'radio',
						'buttons'	=> $buttons,
					];
				}
				else
				{
					$btn_options = (isset($tpl_type['options']) && is_array($tpl_type['options'])) ? $tpl_type['options'] : [];
					$tpl = [
						'tag'		=> 'input',
						'class'		=> $btn_options['class'] ?? '',
						'id'		=> $key,
						'type'		=> $btn_options['type'] ?? 'button',
						'name'		=> $btn_options['name'] ?? $name,
						'value'		=> $btn_options['value'] ?? '',
					];
				}
			}
			else
			{
				$tpl = $return;
			}
		break;

		default:
		break;
	}

	if (isset($vars['append']))
	{
		if (is_array($tpl))
		{
			$tpl['append'] = $vars['append'];
		}
		else
		{
			$tpl .= $vars['append'];
		}
	}

	$new = $new_ary;
	/**
	* Overwrite the html code we display for the config value
	*
	* @event core.build_config_template
	* @var	array			tpl_type	Config type array:
	*							0 => data type
	*							1 [optional] => string: size, int: minimum
	*							2 [optional] => string: max. length, int: maximum
	* @var	string			key			Should be used for the id attribute in html
	* @var	array			new			Array with the config values we display
	* @var	string			name		Should be used for the name attribute
	* @var	array			vars		Array with the options for the config
	* @var	array|string	tpl			The resulting html code we display
	* @since 3.1.0-a1
	* @changed 4.0.0-a1	The event location's function renamed from build_config_template() to phpbb_build_cfg_template()
	*/
	$vars = array('tpl_type', 'key', 'new', 'name', 'vars', 'tpl');
	extract($phpbb_dispatcher->trigger_event('core.build_config_template', compact($vars)));
	$new_ary = $new;
	unset($new);

	return $tpl;
}

/**
* Going through a config array and validate values, writing errors to $error. The validation method  accepts parameters separated by ':' for string and int.
* The first parameter defines the type to be used, the second the lower bound and the third the upper bound. Only the type is required.
*/
function validate_config_vars($config_vars, &$cfg_array, &$error)
{
	global $phpbb_root_path, $user, $phpbb_dispatcher, $phpbb_filesystem, $language;

	$type	= 0;
	$min	= 1;
	$max	= 2;

	foreach ($config_vars as $config_name => $config_definition)
	{
		if (!isset($cfg_array[$config_name]) || strpos($config_name, 'legend') !== false)
		{
			continue;
		}

		if (!isset($config_definition['validate']))
		{
			continue;
		}

		$validator = explode(':', $config_definition['validate']);

		// Validate a bit. ;) (0 = type, 1 = min, 2= max)
		switch ($validator[$type])
		{
			case 'url':
			case 'csv':
			case 'cookie_name':
				if ($validator[$type] == 'url')
				{
					$cfg_array[$config_name] = trim($cfg_array[$config_name]);

					if (!empty($cfg_array[$config_name]) && !preg_match('#^' . get_preg_expression('url') . '$#iu', $cfg_array[$config_name]))
					{
						$error[] = $language->lang('URL_INVALID', $language->lang($config_definition['lang']));
					}
				}
				else if ($validator[$type] == 'csv')
				{
					// Validate comma separated values
					$unfiltered_array = explode(',', $cfg_array[$config_name]);
					$filtered_array = array_filter($unfiltered_array);
					if (!empty($filtered_array) && count($unfiltered_array) !== count($filtered_array))
					{
						$error[] = $language->lang('CSV_INVALID', $language->lang($config_definition['lang']));
					}

				}
				else if ($validator[$type] == 'cookie_name')
				{
					// Cookie names are restricted to the characters accepted by \phpbb\request\request::variable_names()
					if (!preg_match('/^[a-zA-Z0-9_\-]+$/D', $cfg_array[$config_name]))
					{
						$error[] = $language->lang('COOKIE_NAME_INVALID');
					}
				}
			// no break here

			case 'string':
				$length = utf8_strlen($cfg_array[$config_name]);

				// the column is a VARCHAR
				$validator[$max] = (isset($validator[$max])) ? min(255, $validator[$max]) : 255;

				if (isset($validator[$min]) && $length < $validator[$min])
				{
					$error[] = sprintf($user->lang['SETTING_TOO_SHORT'], $user->lang[$config_definition['lang']], $validator[$min]);
				}
				else if (isset($validator[$max]) && $length > $validator[2])
				{
					$error[] = sprintf($user->lang['SETTING_TOO_LONG'], $user->lang[$config_definition['lang']], $validator[$max]);
				}
			break;

			case 'bool':
				$cfg_array[$config_name] = ($cfg_array[$config_name]) ? 1 : 0;
			break;

			case 'int':
				$cfg_array[$config_name] = (int) $cfg_array[$config_name];

				if (isset($validator[$min]) && $cfg_array[$config_name] < $validator[$min])
				{
					$error[] = sprintf($user->lang['SETTING_TOO_LOW'], $user->lang[$config_definition['lang']], $validator[$min]);
				}
				else if (isset($validator[$max]) && $cfg_array[$config_name] > $validator[$max])
				{
					$error[] = sprintf($user->lang['SETTING_TOO_BIG'], $user->lang[$config_definition['lang']], $validator[$max]);
				}

				if (strpos($config_name, '_max') !== false)
				{
					// Min/max pairs of settings should ensure that min <= max
					// Replace _max with _min to find the name of the minimum
					// corresponding configuration variable
					$min_name = str_replace('_max', '_min', $config_name);

					if (isset($cfg_array[$min_name]) && is_numeric($cfg_array[$min_name]) && $cfg_array[$config_name] < $cfg_array[$min_name])
					{
						// A minimum value exists and the maximum value is less than it
						$error[] = sprintf($user->lang['SETTING_TOO_LOW'], $user->lang[$config_definition['lang']], (int) $cfg_array[$min_name]);
					}
				}
			break;

			case 'email':
				if (!preg_match('/^' . get_preg_expression('email') . '$/i', $cfg_array[$config_name]))
				{
					$error[] = $user->lang['EMAIL_INVALID_EMAIL'];
				}
			break;

			// Absolute path
			case 'script_path':
				if (!$cfg_array[$config_name])
				{
					break;
				}

				$destination = str_replace('\\', '/', $cfg_array[$config_name]);

				if ($destination !== '/')
				{
					// Adjust destination path (no trailing slash)
					if (substr($destination, -1, 1) == '/')
					{
						$destination = substr($destination, 0, -1);
					}

					$destination = str_replace(array('../', './'), '', $destination);

					if ($destination[0] != '/')
					{
						$destination = '/' . $destination;
					}
				}

				$cfg_array[$config_name] = trim($destination);

			break;

			// Absolute path
			case 'lang':
				if (!$cfg_array[$config_name])
				{
					break;
				}

				$cfg_array[$config_name] = basename($cfg_array[$config_name]);

				if (!file_exists($phpbb_root_path . 'language/' . $cfg_array[$config_name] . '/'))
				{
					$error[] = $user->lang['WRONG_DATA_LANG'];
				}
			break;

			// Relative path (appended $phpbb_root_path)
			case 'rpath':
			case 'rwpath':
				if (!$cfg_array[$config_name])
				{
					break;
				}

				$destination = $cfg_array[$config_name];

				// Adjust destination path (no trailing slash)
				if (substr($destination, -1, 1) == '/' || substr($destination, -1, 1) == '\\')
				{
					$destination = substr($destination, 0, -1);
				}

				$destination = str_replace(array('../', '..\\', './', '.\\'), '', $destination);
				if ($destination && ($destination[0] == '/' || $destination[0] == "\\"))
				{
					$destination = '';
				}

				$cfg_array[$config_name] = trim($destination);

			// Path being relative (still prefixed by phpbb_root_path), but with the ability to escape the root dir...
			case 'path':
			case 'wpath':

				if (!$cfg_array[$config_name])
				{
					break;
				}

				$cfg_array[$config_name] = trim($cfg_array[$config_name]);

				// Make sure no NUL byte is present...
				if (strpos($cfg_array[$config_name], "\0") !== false || strpos($cfg_array[$config_name], '%00') !== false)
				{
					$cfg_array[$config_name] = '';
					break;
				}

				$path = $phpbb_root_path . $cfg_array[$config_name];

				if (!file_exists($path))
				{
					$error[] = sprintf($user->lang['DIRECTORY_DOES_NOT_EXIST'], $cfg_array[$config_name]);
				}

				if (file_exists($path) && !is_dir($path))
				{
					$error[] = sprintf($user->lang['DIRECTORY_NOT_DIR'], $cfg_array[$config_name]);
				}

				// Check if the path is writable
				if ($config_definition['validate'] == 'wpath' || $config_definition['validate'] == 'rwpath')
				{
					if (file_exists($path) && !$phpbb_filesystem->is_writable($path))
					{
						$error[] = sprintf($user->lang['DIRECTORY_NOT_WRITABLE'], $cfg_array[$config_name]);
					}
				}

			break;

			default:
				/**
				* Validate a config value
				*
				* @event core.validate_config_variable
				* @var	array	cfg_array	Array with config values
				* @var	string	config_name	Name of the config we validate
				* @var	array	config_definition	Array with the options for
				*									this config
				* @var	array	error		Array of errors, the errors should
				*							be strings only, language keys are
				*							not replaced afterwards
				* @since 3.1.0-a1
				*/
				$vars = array('cfg_array', 'config_name', 'config_definition', 'error');
				extract($phpbb_dispatcher->trigger_event('core.validate_config_variable', compact($vars)));
			break;
		}
	}

	return;
}

/**
* Checks whatever or not a variable is OK for use in the Database
* param mixed $value_ary An array of the form array(array('lang' => ..., 'value' => ..., 'column_type' =>))'
* param mixed $error The error array
*/
function validate_range($value_ary, &$error)
{
	global $user;

	$column_types = array(
		'BOOL'	=> array('php_type' => 'int', 		'min' => 0, 				'max' => 1),
		'USINT'	=> array('php_type' => 'int',		'min' => 0, 				'max' => 65535),
		'UINT'	=> array('php_type' => 'int', 		'min' => 0, 				'max' => (int) 0x7fffffff),
		// Do not use (int) 0x80000000 - it evaluates to different
		// values on 32-bit and 64-bit systems.
		// Apparently -2147483648 is a float on 32-bit systems,
		// despite fitting in an int, thus explicit cast is needed.
		'INT'	=> array('php_type' => 'int', 		'min' => (int) -2147483648,	'max' => (int) 0x7fffffff),
		'TINT'	=> array('php_type' => 'int',		'min' => -128,				'max' => 127),

		'VCHAR'	=> array('php_type' => 'string', 	'min' => 0, 				'max' => 255),
	);
	foreach ($value_ary as $value)
	{
		$column = explode(':', $value['column_type']);
		if (!isset($column_types[$column[0]]))
		{
			continue;
		}
		else
		{
			$type = $column_types[$column[0]];
		}

		switch ($type['php_type'])
		{
			case 'string' :
				$max = (isset($column[1])) ? min($column[1],$type['max']) : $type['max'];
				if (utf8_strlen($value['value']) > $max)
				{
					$error[] = sprintf($user->lang['SETTING_TOO_LONG'], $user->lang[$value['lang']], $max);
				}
			break;

			case 'int':
				$min = (isset($column[1])) ? max($column[1],$type['min']) : $type['min'];
				$max = (isset($column[2])) ? min($column[2],$type['max']) : $type['max'];
				if ($value['value'] < $min)
				{
					$error[] = sprintf($user->lang['SETTING_TOO_LOW'], $user->lang[$value['lang']], $min);
				}
				else if ($value['value'] > $max)
				{
					$error[] = sprintf($user->lang['SETTING_TOO_BIG'], $user->lang[$value['lang']], $max);
				}
			break;
		}
	}
}

/**
* Inserts new config display_vars into an exisiting display_vars array
* at the given position.
* Used by extensions.
*
* @param array $display_vars An array of existing config display vars
* @param array $add_config_vars An array of new config display vars
* @param array $where Where to place the new config vars,
*              before or after an exisiting config, as an array
*              of the form: array('after' => 'config_name') or
*              array('before' => 'config_name').
* @return array The array of config display vars
*/
function phpbb_insert_config_array($display_vars, $add_config_vars, $where)
{
	if (is_array($where) && array_key_exists(current($where), $display_vars))
	{
		$position = array_search(current($where), array_keys($display_vars)) + ((key($where) == 'before') ? 0 : 1);
		$display_vars = array_merge(
			array_slice($display_vars, 0, $position),
			$add_config_vars,
			array_slice($display_vars, $position)
		);
	}

	return $display_vars;
}
