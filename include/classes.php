<?php

class mf_webshop
{
	public $meta_prefix = 'mf_ws_';
	public $cookie_name;
	public $cookie_value;
	public $range_min = "";
	public $range_max = "";
	public $interval_amount = 0;
	public $interval_count = 0;
	public $arr_interval_type_data = [];
	public $post_type_categories = 'mf_category';
	public $post_type_products = 'mf_product';
	public $post_type_variations = __CLASS__.'_variation';
	public $post_type_custom_categories = 'mf_cust_cat';
	public $post_type_document_type = 'mf_doc_type';
	public $post_type_orders = __CLASS__.'_orders';
	public $post_type_location = 'mf_location';
	public $post_type_customers = 'mf_customer';
	public $post_type_delivery_type = 'mf_delivery';
	public $template_used = [];
	public $product_id = 0;
	public $product_meta;
	public $product_title;
	public $product_description;
	public $product_has_content;
	public $arr_category_id;
	public $product_image;
	public $product_price;
	public $product_url;
	public $product_time_limit;
	public $show_in_result;
	public $product_has_email;
	public $size_amount;
	public $price_amount;
	public $number_amount;
	public $search_url;
	public $product_coordinates;
	public $product_map;
	public $product_categories;
	public $product_address;
	public $product_location;
	public $product_data;
	public $product_clock;
	public $result;
	public $meta_id;
	public $meta_title;
	public $meta_name;
	public $meta_type;
	public $meta_public;
	public $meta_symbol;

	public $order_cart_hash;
	public $arr_meta_keys = ['first_name', 'last_name', 'contact_phone', 'contact_email', 'address_street', 'address_zip', 'address_city']; //, 'address_co', 'address_country'
	public $order_details;

	public $footer_output;

	function __construct()
	{
		$this->cookie_name = $this->meta_prefix.'cart'.COOKIEHASH;
		//$this->cookie_value = md5($this->meta_prefix.'cart_'.apply_filters('get_visitor_fingerprint', ""));
		//$this->cookie_value = hash_hmac('sha256', $this->meta_prefix.'cart_'.apply_filters('get_visitor_fingerprint', ""), AUTH_KEY);
		$this->cookie_value = bin2hex(random_bytes(16));

		$this->product_time_limit = get_option_or_default('setting_webshop_product_time_limit', 20);
	}

	function set_cookie()
	{
		if(!headers_sent())
		{
			setcookie(
				$this->cookie_name,
				$this->cookie_value,
				[
					'expires' => strtotime("+1 month"),
					'path' => COOKIEPATH,
					'domain' => defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
					'secure' => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				]
			);
		}

		$_COOKIE[$this->cookie_name] = $this->cookie_value;

		return $_COOKIE[$this->cookie_name];
	}

	function get_cookie($set_cookie_if_not_set = true)
	{
		$out = "";

		if(isset($_COOKIE[$this->cookie_name]))
		{
			$out = $_COOKIE[$this->cookie_name];
		}

		else if($set_cookie_if_not_set == true)
		{
			$this->set_cookie();
		}

		return $out;
	}

	function get_category_colors($data = [])
	{
		global $wpdb;

		if(!isset($data['type'])){	$data['type'] = 'category_icon_color';}

		$result = [];

		$result_temp = $wpdb->get_results($wpdb->prepare("SELECT ID, meta_value FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE post_type = %s AND meta_key = %s AND meta_value != '' GROUP BY ID", $this->post_type_categories, $this->meta_prefix.$data['type']));

		$result = array_merge($result, $result_temp);

		return $result;
	}

	function get_post_name_for_type($type)
	{
		global $wpdb, $obj_base;

		return $obj_base->get_var($wpdb->prepare("SELECT post_name FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE post_type = %s AND post_status = %s AND post_password = '' AND meta_key = %s AND meta_value = %s GROUP BY ID LIMIT 0, 1", $this->post_type_document_type, 'publish', $this->meta_prefix.'document_type', $type));
	}

	function create_product_event_connection($post_id = 0)
	{
		global $wpdb;

		if($post_id > 0)
		{
			$post_title = get_the_title($post_id);
			$post_author = get_post_field('post_author', $post_id);
		}

		else
		{
			$post_title = get_user_info();
			$post_author = get_current_user_id();
		}

		$event_id = 0;

		if(is_plugin_active("mf_calendar/index.php"))
		{
			global $obj_calendar;

			if(!isset($obj_calendar))
			{
				$obj_calendar = new mf_calendar();
			}

			$event_post_name = $this->get_post_name_for_type('event');

			if($event_post_name != '')
			{
				$event_id = get_post_meta($post_id, $this->meta_prefix.$event_post_name, true);

				if(!($event_id > 0))
				{
					$event_id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_title = %s AND post_author = '%d' AND post_parent = '0'", $obj_calendar->post_type, $post_title, $post_author));

					if($event_id > 0)
					{
						update_post_meta($post_id, $this->meta_prefix.$event_post_name, $event_id);
					}
				}

				if(!($event_id > 0))
				{
					$event_id = wp_insert_post(array(
						'post_title' => $post_title,
						'post_type' => $obj_calendar->post_type,
						'post_status' => 'publish',
						'post_author' => $post_author,
					));

					update_post_meta($post_id, $this->meta_prefix.$event_post_name, $event_id);
				}
			}
		}
	}

	function is_between($data)
	{
		$out = false;

		$value_min = $data['value'][0];
		$value_max = (isset($data['value'][1]) ? $data['value'][1] : '');
		$compare_min = $data['compare'][0];
		$compare_max = $data['compare'][1];

		if($value_min >= $compare_min && $value_min <= $compare_max)
		{
			$out = true;
		}

		else if($value_max != '' && $value_max >= $compare_min && $value_max <= $compare_max)
		{
			$out = true;
		}

		if(isset($data['value'][1]))
		{
			$value_max = $data['value'][1];

			if($compare_min >= $value_min && $compare_min <= $value_max)
			{
				$out = true;
			}

			else if($compare_max >= $value_min && $compare_max <= $value_max)
			{
				$out = true;
			}
		}

		return $out;
	}

	function get_document_types_for_select($data = [])
	{
		global $wpdb;

		if(!isset($data['add_choose_here'])){	$data['add_choose_here'] = true;}
		if(!isset($data['include'])){			$data['include'] = '';}

		$query_where_key = $query_where_value = "";

		if($data['include'] != '')
		{
			$query_where_key = "meta_value = %s";
			$query_where_value = $data['include'];
		}

		$arr_data = [];

		if($data['add_choose_here'] == true)
		{
			$arr_data[''] = "-- ".__("Choose Here", 'lang_webshop')." --";
		}

		$result = $this->get_document_types(array(
			'select' => "ID, post_title",
			'join' => "INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = '".$this->meta_prefix."document_type'",
			'where_key' => $query_where_key,
			'where_value' => $query_where_value,
		));

		foreach($result as $r)
		{
			$arr_data[$r->ID] = esc_attr($r->post_title);
		}

		return $arr_data;
	}

	function get_sort_for_select($include = [])
	{
		$arr_data = [];

		if(!is_array($include) || count($include) == 0 || in_array('alphabetical', $include))
		{
			$arr_data['alphabetical'] = __("A-Z", 'lang_webshop');
		}

		if(!is_array($include) || count($include) == 0 || in_array('menu_order', $include))
		{
			$arr_data['menu_order'] = __("Menu Order", 'lang_webshop');
		}

		if(!is_array($include) || count($include) == 0 || in_array('newest', $include) || in_array('latest', $include))
		{
			$arr_data['latest'] = __("Latest", 'lang_webshop');
		}

		/*if(!is_array($include) || count($include) == 0 || in_array('popular', $include))
		{
			if(is_plugin_active("mf_form/index.php"))
			{
				$arr_data['popular'] = __("Popularity", 'lang_webshop');
			}
		}*/

		if(!is_array($include) || count($include) == 0 || in_array('random', $include))
		{
			$arr_data['random'] = __("Random", 'lang_webshop');
		}

		if(!is_array($include) || count($include) == 0 || in_array('size', $include))
		{
			if($this->get_post_name_for_type('size') != '')
			{
				$arr_data['size'] = __("Size", 'lang_webshop');
			}
		}

		return $arr_data;
	}

	function get_types_for_select()
	{
		$arr_data = array(
			'group_information' => "-- ".__("Information", 'lang_webshop')." --",
				'heading' => __("Heading", 'lang_webshop'),
				'description' => __("Description", 'lang_webshop'),
				'content' => __("Content", 'lang_webshop'),
				//'label' => __("Label", 'lang_webshop'),
				'product_type' => __("Product Type", 'lang_webshop'),
			'group_input' => "-- ".__("Input", 'lang_webshop')." --",
				'text' => __("Text", 'lang_webshop'),
				//'textarea' => __("Textarea", 'lang_webshop'),
				//'date' => __("Date", 'lang_webshop'),
				'email' => __("E-mail", 'lang_webshop'),
				'phone' => __("Phone Number", 'lang_webshop'),
				'url' => __("URL", 'lang_webshop'),
				//'clock' => __("Clock", 'lang_webshop'),
				//'checkbox' => __("Checkbox", 'lang_webshop'),
			'group_special_input' => "-- ".__("Special Input", 'lang_webshop')." --",
				//'color' => __("Color Picker", 'lang_webshop'),
				//'event' => __("Event", 'lang_webshop'),
				//'page' => __("Page", 'lang_webshop'),
				//'file_advanced' => __("File", 'lang_webshop'),
				'categories' => __("Categories", 'lang_webshop'),
				//'categories_v2' => __("Categories", 'lang_webshop')." (v2)",
				//'custom_categories' => __("Custom Categories", 'lang_webshop'),
				//'social' => __("Social Feed", 'lang_webshop'),
				//'overlay' => __("Overlay", 'lang_webshop'),
			'group_numbers' => "-- ".__("Numbers", 'lang_webshop')." --",
				//'number' => __("Number", 'lang_webshop'),
				'price' => __("Price", 'lang_webshop'),
				'size' => __("Size", 'lang_webshop'),
				'stock' => __("Stock", 'lang_webshop'),
				'cart_max' => __("Cart Max", 'lang_webshop'),
				//'interval' => __("Interval", 'lang_webshop'),
			'group_location' => "-- ".__("Location", 'lang_webshop')." --",
				'city' => __("City", 'lang_webshop'),
				'location' => __("Location", 'lang_webshop'),
				'address' => __("Address", 'lang_webshop'),
				'local_address' => __("Local Address", 'lang_webshop'),
				//'coordinates' => __("Coordinates", 'lang_webshop'),
				//'gps' => __("Map", 'lang_webshop'),
			'group_formatting' => "-- ".__("Formatting", 'lang_webshop')." --",
				'divider' => __("Divider", 'lang_webshop'),
		);

		$arr_data = apply_filters('get_webshop_filters_for_select', $arr_data);

		return $arr_data;
	}

	function get_payment_alternatives_for_select($type)
	{
		switch($type)
		{
			case 'admin':
				$arr_data = [
					'swish_manual' => __("Swish", 'lang_webshop')." (".__("Company", 'lang_webshop').")",
					'swish' => __("Swish", 'lang_webshop')." (".__("Merchant", 'lang_webshop').")",
					'stripe_test' => __("Card", 'lang_webshop')." (".__("Test", 'lang_webshop').")",
					'stripe' => __("Card", 'lang_webshop'),
					'bank_transfer' => __("Bank Transfer Number", 'lang_webshop'),
					'manual' => __("Manual", 'lang_webshop')." (".__("Only for Administrators", 'lang_webshop').")",
					'quote' => __("Quote", 'lang_webshop'),
					'invoice' => __("Invoice", 'lang_webshop'),
					'save' => __("Saved", 'lang_webshop')." (".__("Without Cost", 'lang_webshop').")",
				];
			break;

			default:
			case 'user':
				$arr_data = [
					'swish_manual' => __("Swish", 'lang_webshop'),
					'swish' => __("Swish", 'lang_webshop'),
					'stripe_test' => __("Card", 'lang_webshop')." (".__("Test", 'lang_webshop').")",
					'stripe' => __("Card", 'lang_webshop'),
					'bank_transfer' => __("Bank Transfer Number", 'lang_webshop'),
					'manual' => __("Manual", 'lang_webshop'),
					'quote' => __("Quote", 'lang_webshop'),
					'invoice' => __("Invoice", 'lang_webshop'),
					'save' => __("Saved", 'lang_webshop'),
				];
			break;
		}

		return $arr_data;
	}

	function get_payment_method_name($string)
	{
		$out = "";

		$arr_payment_alternatives = $this->get_payment_alternatives_for_select('user');

		if($string != '' && isset($arr_payment_alternatives[$string]))
		{
			$out .= $arr_payment_alternatives[$string];
		}

		else
		{
			$out .= "<span title='".$string."'>".__("unknown", 'lang_webshop')."</span>";
		}

		return $out;
	}

	function get_prefered_payment_alternative_for_select()
	{
		$arr_data = [
			'' => "-- ".__("Choose Here", 'lang_webshop')." --",
		];

		$setting_webshop_payment_alternatives = get_option_or_default('setting_webshop_payment_alternatives', []);

		foreach($setting_webshop_payment_alternatives as $key)
		{
			$arr_data[$key] = $this->get_payment_method_name($key);
		}

		return $arr_data;
	}

	function get_symbols_for_select()
	{
		global $obj_font_icons;

		if(!isset($obj_font_icons))
		{
			$obj_font_icons = new mf_font_icons();
		}

		$arr_data = array(
			'' => "-- ".__("Choose Here", 'lang_webshop')." --",
		);

		foreach($obj_font_icons->get_array(array('allow_optgroup' => false)) as $icon)
		{
			$arr_data[$icon] = $icon;
		}

		return $arr_data;
	}

	function get_include_on_for_select()
	{
		return array(
			'products' => __("Products", 'lang_webshop'),
			//'events' => __("Events", 'lang_webshop'),
		);
	}

	function get_categories_result($data = [])
	{
		global $wpdb, $obj_base;

		if(!isset($data['include_on'])){			$data['include_on'] = 'products';}
		if(!isset($data['post_parent'])){			$data['post_parent'] = 0;}
		if(!isset($data['limit'])){					$data['limit'] = 0;}

		$query_limit = "";

		if($data['limit'] > 0)
		{
			$query_limit = " LIMIT 0, ".$data['limit'];
		}

		return $obj_base->get_results($wpdb->prepare("SELECT ID, post_title FROM ".$wpdb->posts." LEFT JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_parent = '%d' AND (meta_value = %s OR meta_value IS null) GROUP BY ID ORDER BY menu_order ASC".$query_limit, $this->meta_prefix.'include_on', $this->post_type_categories, 'publish', $data['post_parent'], $data['include_on']));
	}

	function get_categories_for_select($data = [])
	{
		if(!isset($data['add_choose_here'])){		$data['add_choose_here'] = true;}
		if(!isset($data['display_icons'])){			$data['display_icons'] = false;}

		$arr_data = [];

		if($data['add_choose_here'])
		{
			$arr_data[''] = "-- ".__("Choose Category Here", 'lang_webshop')." --";
		}

		$result = $this->get_categories_result($data);

		if($data['display_icons'])
		{
			global $obj_font_icons;

			if(!isset($obj_font_icons))
			{
				$obj_font_icons = new mf_font_icons();
			}
		}

		foreach($result as $r)
		{
			$post_id = $r->ID;
			$post_title = esc_attr($r->post_title);

			if($data['display_icons'])
			{
				$category_icon = get_post_meta($post_id, $this->meta_prefix.'category_icon', true);

				$arr_data[$post_id] = "<span>"
					.$obj_font_icons->get_symbol_tag(array(
						'symbol' => $category_icon,
						'class' => "category_".$post_id,
					))
					.$post_title
				."</span>";
			}

			else
			{
				$arr_data[$post_id] = $post_title;
			}
		}

		return $arr_data;
	}

	function has_categories($data = [])
	{
		if(!isset($data['include_on'])){		$data['include_on'] = 'products';}

		$arr_categories = $this->get_categories_for_select(array('include_on' => $data['include_on'], 'add_choose_here' => false, 'limit' => 2));

		return count($arr_categories);
	}

	function get_doc_types_for_select($data = [])
	{
		if(!isset($data['add_choose_here'])){		$data['add_choose_here'] = true;}

		$arr_data = [];

		if($data['add_choose_here'])
		{
			$arr_data[''] = "-- ".__("Choose Here", 'lang_webshop')." --";
		}

		$arr_data['searchable'] = __("Searchable", 'lang_webshop');
		$arr_data['public'] = __("Results", 'lang_webshop');
		$arr_data['public_single'] = __("Contact Info", 'lang_webshop');
		//$arr_data['quick'] = __("Quick Info", 'lang_webshop');
		//$arr_data['property'] = __("Properties", 'lang_webshop');

		return $arr_data;
	}

	function check_if_previous_post_types_is_saved($option)
	{
		global $wpdb;

		$check_option = "setting_webshop_replace_webshop_";

		$result = $wpdb->get_results($wpdb->prepare("SELECT option_name FROM ".$wpdb->options." WHERE option_name LIKE %s", $check_option."%"));

		if($wpdb->num_rows > 0)
		{
			$arr_options = explode(",", $option);

			foreach($result as $r)
			{
				$option_name = str_replace($check_option, "", $r->option_name);

				if($option_name != '')
				{
					if(!in_array($option_name, $arr_options))
					{
						$arr_options[] = $option_name;
					}
				}

				else
				{
					do_log(sprintf("An option for %s exists in the DB", $r->option_name));
				}
			}

			$option = trim(implode(",", $arr_options), ",");
		}

		return $option;
	}

	function cron_base()
	{
		global $wpdb;

		$obj_cron = new mf_cron();
		$obj_cron->start(__CLASS__);

		if($obj_cron->is_running == false)
		{
			// Add filters if there are none
			###########
			$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' LIMIT 0, 1", $this->post_type_document_type, 'publish'));

			if($wpdb->num_rows == 0)
			{
				wp_insert_post(array(
					'post_type' => $this->post_type_document_type,
					'post_title' => __("In Stock", 'lang_webshop'),
					'post_status' => 'publish',
					'meta_input' => apply_filters('filter_meta_input', array(
						$this->meta_prefix.'document_type' => 'stock',
						$this->meta_prefix.'document_public' => 'yes',
					))
				));

				wp_insert_post(array(
					'post_type' => $this->post_type_document_type,
					'post_title' => __("Cart Max", 'lang_webshop'),
					'post_status' => 'publish',
					'meta_input' => apply_filters('filter_meta_input', array(
						$this->meta_prefix.'document_type' => 'cart_max',
						$this->meta_prefix.'document_public' => 'no',
					))
				));

				wp_insert_post(array(
					'post_type' => $this->post_type_document_type,
					'post_title' => __("Price", 'lang_webshop'),
					'post_status' => 'publish',
					'meta_input' => apply_filters('filter_meta_input', array(
						$this->meta_prefix.'document_type' => 'price',
						$this->meta_prefix.'document_public' => 'yes',
					))
				));

				wp_insert_post(array(
					'post_type' => $this->post_type_document_type,
					'post_title' => __("Type of Product", 'lang_webshop'),
					'post_status' => 'publish',
					'meta_input' => apply_filters('filter_meta_input', array(
						$this->meta_prefix.'document_type' => 'product_type',
						$this->meta_prefix.'document_public' => 'yes',
					))
				));
			}
			###########

			// Remove old non-fulfilled orders
			###########
			$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_parent = '0' AND post_modified < DATE_SUB(NOW(), INTERVAL 1 MONTH)", $this->post_type_orders, 'draft'));

			foreach($result as $r)
			{
				//do_log(__FUNCTION__.": Remove the order #".$r->ID." because it is old and not fulfilled");
				wp_trash_post($r->ID);
			}
			###########

			// Remove products with stock limit from orders that has not been updated within x minutes
			###########
			$stock_post_name = $this->get_post_name_for_type('stock');

			if($stock_post_name != '')
			{
				$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_modified, DATE_SUB('".current_time('mysql')."', INTERVAL ".$this->product_time_limit." MINUTE) AS product_modified_limit FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_modified < DATE_SUB('".current_time('mysql')."', INTERVAL ".$this->product_time_limit." MINUTE)", $this->post_type_orders, 'draft'));

				foreach($result as $r)
				{
					$post_id = $r->ID;
					$post_modified = $r->post_modified;
					$product_modified_limit = $r->product_modified_limit;

					$arr_products_orig = $arr_products = get_post_meta($post_id, $this->meta_prefix.'products', true);

					if(is_array($arr_products))
					{
						foreach($arr_products as $key => $arr_product)
						{
							$product_stock_max = get_post_meta($arr_product['id'], $this->meta_prefix.$stock_post_name, true);

							if($product_stock_max != '')
							{
								//do_log(__FUNCTION__.": Remove <a href='".admin_url("post.php?post=".$arr_product['id']."&action=edit")."'>".$arr_product['id']."</a> from <a href='".admin_url("post.php?post=".$post_id."&action=edit")."'>".$post_id."</a> because ".format_date($post_modified)." < ".format_date($product_modified_limit)." (".$this->product_time_limit." minutes)");

								unset($arr_products[$key]);
							}
						}

						if($arr_products != $arr_products_orig)
						{
							$arr_products = array_values($arr_products);

							$post_data = array(
								'ID' => $post_id,
								'meta_input' => apply_filters('filter_meta_input', array(
									$this->meta_prefix.'products' => $arr_products,
								)),
							);

							if(wp_update_post($post_data) > 0)
							{
								//do_log("I updated (".var_export($post_data, true).")");
							}

							else
							{
								do_log("I could not update (".var_export($post_data, true).")");
							}
						}
					}
				}

				//do_log(__FUNCTION__.": Remove the order #".$r->ID." because it is old and not fulfilled");
			}
			###########

			// Confirm payments
			###################
			$payment_status = 'ordered';

			$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s WHERE post_type = %s AND post_status = %s AND post_password = '' AND meta_value = %s", $this->meta_prefix.'order_status', $this->post_type_orders, 'publish', $payment_status));

			//do_log(__FUNCTION__." - Payments: ".$wpdb->last_query);

			foreach($result as $r)
			{
				$order_id = $r->ID;

				$order_cart_hash = get_post_meta($order_id, $this->meta_prefix.'cart_hash', true);
				//$order_payment_method = get_post_meta($order_id, $this->meta_prefix.'payment_method', true);
				$order_total_sum = get_post_meta($order_id, $this->meta_prefix.'total_sum', true);

				if($order_total_sum > 0)
				{
					$data_temp = array('payment_hash' => $order_id."-".$order_cart_hash, 'payment_amount' => $order_total_sum, 'info' => $this->post_type_orders.":".$order_id);

					if($order_cart_hash != '')
					{
						$payment_status_new = apply_filters('get_payment_status', $payment_status, $data_temp);

						if($payment_status_new != $payment_status)
						{
							//do_log(__FUNCTION__.": Update #".$order_id." - ".$payment_status." -> ".$payment_status_new);
							update_post_meta($order_id, $this->meta_prefix.'order_status', $payment_status_new);
						}

						else
						{
							//do_log(__FUNCTION__.": Same status #".$order_id." ".$payment_status." != ".$payment_status_new." (".var_export($data_temp, true).")");
						}
					}

					else
					{
						do_log(__FUNCTION__.": No hash or sum #".$order_id." ".$payment_status." != ".$payment_status_new." (".var_export($data_temp, true).")");
					}
				}
			}
			###################

			replace_post_type(array('old' => 'mf_categories', 'new' => 'mf_category'));
			replace_post_type(array('old' => 'mf_products', 'new' => 'mf_product'));
			replace_post_type(array('old' => 'mf_custom_categories', 'new' => 'mf_cust_cat'));
			replace_post_type(array('old' => 'mf_document_type', 'new' => 'mf_doc_type'));
			replace_post_type(array('old' => 'mf_customers', 'new' => 'mf_customer'));
			replace_post_type(array('old' => 'mf_delivery_type', 'new' => 'mf_delivery'));

			mf_uninstall_plugin(array(
				'options' => array('setting_webshop_option_types', 'setting_webshop_display_images', 'setting_webshop_max_file_uploads', 'setting_webshop_user_updated_notification', 'setting_webshop_user_updated_notification_subject', 'setting_webshop_user_updated_notification_content', 'setting_webshop_title_fields_amount', 'setting_webshop_replace_product_title', 'setting_webshop_replace_product_description', 'setting_webshop_replace_title_information', 'setting_webshop_replace_title_settings', 'setting_webshop_replace_title_contact_info', 'setting_webshop_replace_title_quick_info', 'setting_webshop_replace_title_properties', 'setting_local_storage', 'settings_color_button_hover', 'settings_text_color_button_hover', 'settings_color_button_2_hover', 'setting_webshop_mobile_breakpoint', 'setting_webshop_require_payment', 'setting_webshop_allow_individual_contant', 'setting_product_default_image', 'setting_ghost_title', 'setting_ghost_image', 'setting_ghost_text', 'setting_webshop_color_button', 'setting_webshop_text_color_button', 'setting_webshop_color_button_2', 'setting_color_button_negative', 'setting_show_categories', 'setting_webshop_activate_frontend_admin', 'setting_webshop_payment_form', 'setting_webshop_product_template', 'setting_quote_form_single', 'setting_quote_form', 'setting_webshop_replace_categories_slug', 'setting_webshop_replace_products_slug', 'setting_webshop_replace_webshop', 'setting_webshop_replace_doc_types', 'setting_webshop_replace_categories', 'setting_webshop_replace_enter_title_here', 'setting_webshop_replace_products', 'setting_webshop_replace_product', 'setting_webshop_display_breadcrumbs', 'setting_replace_search_result_info', 'setting_webshop_replace_filter_products', 'setting_replace_return_to_search', 'setting_webshop_replace_too_many', 'setting_replace_quote_request', 'setting_webshop_replace_none_checked', 'setting_require_search', 'setting_replace_send_request_for_quote', 'setting_webshop_force_individual_contact', 'setting_replace_search_for_another', 'setting_replace_remove_from_search', 'setting_replace_add_to_search', 'setting_webshop_map_placement', 'setting_webshop_symbol_inactive', 'setting_webshop_symbol_inactive_image', 'setting_webshop_symbol_active', 'setting_webshop_symbol_active_image', 'setting_ghost_inactive_image', 'setting_ghost_active_image', 'setting_map_info', 'setting_webshop_map_button_placement', 'setting_webshop_replace_email_favorites', 'setting_webshop_share_email_content', 'setting_webshop_share_email_subject', 'setting_webshop_replace_favorites_info', 'setting_webshop_switch_icon_off', 'setting_webshop_switch_icon_on', 'setting_quote_form_popup', 'setting_webshop_replace_hide_map', 'setting_webshop_replace_show_map', 'setting_webshop_allow_multiple_categories', 'setting_webshop_color_info', 'setting_webshop_text_color_info', 'setting_show_all_min', 'setting_search_max', 'setting_map_visibility', 'setting_map_visibility_mobile', 'setting_webshop_swish_certificate_password', 'setting_webshop_display_filter'),
				'tables' => array('webshop_order', 'webshop_product2user', 'webshop_sent'),
			));
		}

		$obj_cron->end();
	}

	function combined_head()
	{
		do_action('load_grid_columns');

		$plugin_base_include_url = plugins_url()."/mf_base/include/";
		$plugin_include_url = plugin_dir_url(__FILE__);

		mf_enqueue_style('style_webshop_buy_button', $plugin_include_url."style_buy_button.css");
		mf_enqueue_style('style_webshop', $plugin_include_url."style.css");
		mf_enqueue_style('style_bb', $plugin_base_include_url."backbone/style.css");
	}

	function does_shop_have_addon()
	{
		global $wpdb;

		$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_parent > '0' LIMIT 0, 1", $this->post_type_products, 'publish'));

		$shop_has_addon = ($wpdb->num_rows > 0);

		if($shop_has_addon == false)
		{
			$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s WHERE post_type = %s AND post_status = %s AND post_password = '' AND meta_value != '' LIMIT 0, 1", $this->meta_prefix.'parent_products', $this->post_type_products, 'publish'));

			$shop_has_addon = ($wpdb->num_rows > 0);
		}

		return $shop_has_addon;
	}

	function get_timeline_icons($data)
	{
		$out = "";

		if(!isset($data['cart_has_product'])){	$data['cart_has_product'] = false;}
		if(!isset($data['cart_has_addons'])){	$data['cart_has_addons'] = false;}

		if($data['search_post_id'] > 0)
		{
			$search_post_url = get_the_permalink($data['search_post_id']);

			$class = "";

			if($data['cart_has_product'])
			{
				$class .= ($class != '' ? " " : "")."done";
			}

			if($data['product_id'] == $data['search_post_id'])
			{
				$class .= ($class != '' ? " " : "")."current";
			}

			$out .= "<li".($class != '' ? " class='".$class."'" : "").">
				<a href='".$search_post_url."#webshop/filter=products'><i class='fas fa-sitemap fa-lg' title='".__("Products", 'lang_webshop')."'></i></a>
			</li>";

			if($data['shop_has_addon'])
			{
				$class = "";

				if($data['cart_has_addons'])
				{
					$class .= ($class != '' ? " " : "")."done";
				}

				if($data['product_id'] == $data['search_post_id'])
				{
					$class .= ($class != '' ? " " : "")."current";
				}

				$out .= "<li".($class != '' ? " class='".$class."'" : "").">
					<a href='".$search_post_url."#webshop/filter=addons'><i class='fas fa-puzzle-piece fa-lg' title='".__("Add-ons", 'lang_webshop')."'></i></a>
				</li>";
			}
		}

		if($data['cart_post_id'] > 0)
		{
			$cart_post_url = get_the_permalink($data['cart_post_id']);

			$class = "";

			if($data['product_id'] == $data['cart_post_id'])
			{
				$class .= ($class != '' ? " " : "")."current";
			}

			$out .= "<li".($class != '' ? " class='".$class."'" : "").">
				<a href='".$cart_post_url."'><i class='fas fa-shopping-cart fa-lg' title='".__("Cart", 'lang_webshop')."'></i></a>
			</li>";

			$out .= "<li>
				<a href='#'><i class='fas fa-receipt fa-lg' title='".__("Order Confirmation", 'lang_webshop')."'></i></a>
			</li>";
		}

		return $out;
	}

	function block_render_timeline_callback($attributes)
	{
		global $wpdb, $post;

		$post_id_search = apply_filters('get_block_search', 0, 'mf/webshopsearch');
		$post_id_cart = apply_filters('get_block_search', 0, 'mf/webshopcart');

		$out = "<div".parse_block_attributes(array('class' => "widget webshop_timeline", 'attributes' => $attributes)).">";

			if($post_id_search > 0 || $post_id_cart > 0)
			{
				do_action('load_font_awesome');

				$plugin_include_url = plugin_dir_url(__FILE__);
				mf_enqueue_style('style_webshop_timeline', $plugin_include_url."style_timeline.css");
				mf_enqueue_script('script_webshop_timeline', $plugin_include_url."script_timeline.js", array(
					'ajax_url' => admin_url('admin-ajax.php'),
				));

				$product_id = $post->ID;

				$shop_has_addon = $this->does_shop_have_addon();

				$out .= "<ul data-product_id='".$product_id."' data-search_post_id='".$post_id_search."' data-cart_post_id='".$post_id_cart."' data-shop_has_addon='".$shop_has_addon."'>"
					.$this->get_timeline_icons(['product_id' => $product_id, 'search_post_id' => $post_id_search, 'shop_has_addon' => $shop_has_addon, 'cart_post_id' => $post_id_cart])
				."</ul>";
			}

		$out .= "</div>";

		return $out;
	}

	/*function get_interval_min($value)
	{
		if(strpos($value, "-"))
		{
			list($value_min, $value_max) = explode("-", $value);

			if(!($value_max > $value_min))
			{
				$value_max = pow($value_min, 2);
			}
		}

		else
		{
			$setting_range_min_default = get_option_or_default('setting_range_min_default', 10);

			if(!is_numeric($value))
			{
				$value = 1;
			}

			$value_min = ($value * ($setting_range_min_default / 100));
			$value_max = $value;
		}

		return array($value_min, $value_max);
	}*/

	function block_render_search_callback($attributes)
	{
		global $wpdb, $obj_font_icons;

		if(!isset($attributes['webshop_search'])){				$attributes['webshop_search'] = 'yes';}
		if(!isset($attributes['webshop_filter'])){				$attributes['webshop_filter'] = 'no';}
		if(!isset($attributes['webshop_default_category'])){	$attributes['webshop_default_category'] = '';}

		if(!isset($obj_font_icons))
		{
			$obj_font_icons = new mf_font_icons();
		}

		$this->combined_head();

		do_action('load_font_awesome');
		do_action('load_image_fallback');

		$plugin_base_include_url = plugins_url()."/mf_base/include/";
		$plugin_include_url = plugin_dir_url(__FILE__);

		//mf_enqueue_style('style_webshop_cart_icon', $plugin_include_url."style_cart_icon.css");
		mf_enqueue_script('script_webshop_cart_icon', $plugin_include_url."script_cart_icon.js", array(
			'ajax_url' => admin_url('admin-ajax.php'),
		));

		mf_enqueue_script('underscore');
		mf_enqueue_script('backbone');
		mf_enqueue_script('script_base_plugins', $plugin_base_include_url."backbone/bb.plugins.js");

		mf_enqueue_script('script_webshop_router', $plugin_include_url."backbone/bb.router.js");
		mf_enqueue_script('script_webshop_models', $plugin_include_url."backbone/bb.models.js", array('ajax_url' => admin_url('admin-ajax.php')));
		mf_enqueue_script('script_webshop_views', $plugin_include_url."backbone/bb.views.js", array(
			'site_url' => get_site_url(),
		));

		mf_enqueue_script('script_base_init', $plugin_base_include_url."backbone/bb.init.js");

		$out = "<div".parse_block_attributes(array('class' => "widget webshop_widget square webshop_search", 'attributes' => $attributes)).">
			<form".apply_filters('get_form_attr', "").">";

				if($attributes['webshop_search'] == 'yes')
				{
					$out .= show_textfield(array('name' => 'search_text', 'placeholder' => __("Search", 'lang_webshop')));
				}

				/*$name_choose_here = "-- ".__("Choose Here", 'lang_webshop')." --";

				$setting_webshop_display_sort = get_option('setting_webshop_display_sort');

				if($setting_webshop_display_sort == 'yes')
				{
					$setting_webshop_display_sort = array('latest', 'random', 'alphabetical', 'menu_order', 'size');
				}

				if(is_array($setting_webshop_display_sort) && count($setting_webshop_display_sort) > 1)
				{
					$setting_webshop_sort_default = get_option('setting_webshop_sort_default', 'menu_order');

					$out .= show_form_alternatives(array('data' => $this->get_sort_for_select($setting_webshop_display_sort), 'name' => 'order', 'text' => __("Sort By", 'lang_webshop'), 'value' => $setting_webshop_sort_default));
				}*/

				if($attributes['webshop_filter'] != 'no')
				{
					$result = $this->get_document_types(array('select' => "ID, post_status, post_title, post_name", 'join' => "INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = '".$this->meta_prefix."document_searchable'", 'where_key' => "meta_value = %s", 'where_value' => 'yes', 'order' => "menu_order ASC"));

					$this->set_interval_amount($result);

					foreach($result as $r)
					{
						$post_id = $r->ID;
						$post_title = esc_attr($r->post_title);
						$post_name = $r->post_name;

						$post_custom_type = get_post_meta($post_id, $this->meta_prefix.'document_type', true);
						$post_custom_symbol = get_post_meta($post_id, $this->meta_prefix.'document_symbol', true);
						$post_custom_required = get_post_meta($post_id, $this->meta_prefix.'document_searchable_required', true);
						$post_document_display_on_categories = get_post_meta($post_id, $this->meta_prefix.'document_display_on_categories', false);

						$arr_attributes = [];

						if(is_array($post_document_display_on_categories) && count($post_document_display_on_categories) > 0)
						{
							$arr_attributes['condition_type'] = 'show_this_if';
							$arr_attributes['condition_selector'] = 'category';
							$arr_attributes['condition_value'] = $post_document_display_on_categories;
						}

						$custom_class = " class='".$post_custom_type."'";

						$symbol_tag = $obj_font_icons->get_symbol_tag(array('symbol' => $post_custom_symbol));

						if($symbol_tag != '')
						{
							$post_title = $symbol_tag."&nbsp;".$post_title;
						}

						switch($post_custom_type)
						{
							/*case 'checkbox':
								$out .= show_checkbox(array('name' => $post_name, 'text' => $post_title, 'value' => 1, 'compare' => isset($_REQUEST[$post_name]), 'required' => ($post_custom_required == 'yes')));
							break;*/

							case 'categories':
								$out .= show_select(array('data' => $this->get_categories_for_select(array('include_on' => 'products')), 'name' => $post_name, 'value' => check_var($post_name, 'char', true, $attributes['webshop_default_category']), 'field_class' => "mf_form_field ".$post_custom_type, 'required' => ($post_custom_required == 'yes'))); //, 'text' => $post_title
							break;

							/*case 'categories_v2':
								$out .= show_form_alternatives(array('data' => $this->get_categories_for_select(array('include_on' => 'events', 'display_icons' => true, 'add_choose_here' => false)), 'name' => $post_name, 'value' => check_var($post_name, 'char'), 'class' => "product_categories category_icon", 'required' => ($post_custom_required == 'yes')));
							break;

							case 'custom_categories':
								$post_id_temp = $wpdb->get_var($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_name = %s", $this->post_type_document_type, $post_name));

								$arr_data = [];
								get_post_children(array(
									'add_choose_here' => true,
									'post_type' => $this->post_type_custom_categories,
									'join' => " INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = '".$this->meta_prefix."document_type'",
									'where' => "meta_value = '".esc_sql($post_id_temp)."'",
									//'debug' => true,
								), $arr_data);

								$out .= show_select(array('data' => $arr_data, 'name' => $post_name, 'text' => $post_title, 'value' => check_var($post_name, 'char'), 'required' => ($post_custom_required == 'yes')));
							break;

							case 'location':
								$arr_data = array(
									'' => $name_choose_here,
								);

								$location_post_name = $this->get_post_name_for_type('location');

								get_post_children(array(
									'post_type' => $this->post_type_location,
									'post_status' => 'publish',
								), $arr_data);

								// Filter those locations that aren't used
								foreach($arr_data as $key => $value)
								{
									if($key > 0)
									{
										$result = $this->get_products_from_location($key);

										if(count($result) == 0)
										{
											unset($arr_data[$key]);
										}
									}
								}

								$out .= show_select(array('data' => $arr_data, 'name' => $post_name, 'text' => $post_title, 'value' => check_var($post_name, 'char'), 'required' => ($post_custom_required == 'yes'), 'attributes' => $arr_attributes));
							break;

							case 'number':
							case 'price':
							case 'size':
							case 'address':
							case 'local_address':
								$is_numeric = in_array($post_custom_type, array('number', 'price', 'size'));

								$arr_data = array(
									'' => $name_choose_here,
								);

								$result = $this->get_list();

								foreach($result as $r)
								{
									$page_id = $r->ID;

									$post_meta = get_post_meta($page_id, $this->meta_prefix.$post_name, true);

									if($is_numeric)
									{
										$arr_data[$post_meta] = $post_meta;

										$this->set_range($post_meta);
									}

									else
									{
										$arr_data[$post_meta] = $post_meta;
									}
								}

								if($is_numeric)
								{
									if(count($arr_data) > 5)
									{
										$arr_data = array(
											'' => $name_choose_here
										);

										$this->calculate_range($arr_data);
									}
								}

								$out .= show_select(array('data' => $arr_data, 'name' => $post_name, 'text' => $post_title, 'value' => check_var($post_name, 'char'), 'required' => ($post_custom_required == 'yes'), 'attributes' => $arr_attributes));
							break;

							case 'interval':
								$this->increase_count();

								$post_title = get_post_meta_or_default($post_id, $this->meta_prefix.'document_alt_text', true, $post_title);

								$this->add_interval_type($post_name, $post_title);

								$result = $this->get_list();

								foreach($result as $r)
								{
									$page_id = $r->ID;

									$post_meta = get_post_meta($page_id, $this->meta_prefix.$post_name, true);

									list($post_meta_min, $post_meta_max) = $this->get_interval_min($post_meta);

									$this->set_range($post_meta_min);
								}

								$has_equal_amount = $this->has_equal_amount($post_title, $name_choose_here);

								if($has_equal_amount != '')
								{
									$out .= "<div".$custom_class.">".$has_equal_amount."</div>";
								}
							break;

							case 'heading':
								$out .= "<h3".$custom_class.">".$post_title."</h3>";
							break;

							case 'coordinates':
							case 'gps':
								$out .= show_textfield(array('type' => 'range', 'name' => $post_name, 'text' => __("Distance", 'lang_webshop'), 'value' => check_var($post_name, 'char'), 'xtra' => "min='0' max='500'"));
							break;

							case 'label':
								$out .= "<label".$custom_class.">".$post_title."</label>";
							break;

							case 'divider':
								$out .= "<hr".$custom_class.">";
							break;

							case 'overlay':
								// Do nothing
							break;

							default:
								do_log("The type ".$post_custom_type." does not have a case (".$post_id." -> search)");
							break;*/
						}
					}
				}

				else if($attributes['webshop_default_category'] > 0)
				{
					$category_post_name = $this->get_post_name_for_type('categories');

					$out .= input_hidden(array('name' => $category_post_name, 'value' => $attributes['webshop_default_category'], 'allow_empty' => true));
				}

				$out .= "<ul class='grid_columns'><li class='loading'>".apply_filters('get_loading_animation', '', ['class' => "fa-3x"])."</li></ul>"
			."</form>"
			.$this->get_templates(array('type' => 'products'))
		."</div>";

		return $out;
	}

	function calculate_ssn_check_number($personal_numbers)
	{
		$weight = array(2, 1, 2, 1, 2, 1, 2, 1, 2);
		$sum = 0;

		for($i = 0; $i < 9; $i++)
		{
			$number_temp = substr($personal_numbers, $i, 1);

			if(!is_numeric($number_temp))
			{
				do_log(__FUNCTION__." - Not a number: ".$personal_numbers."[".$i."] -> ".$number_temp);
			}

			$product = ($number_temp * $weight[$i]);
			$sum += (floor($product / 10) + $product % 10);
		}

		return ((10 - ($sum % 10)) % 10);
	}

	function check_product_ssn($product_ssn)
	{
		$out = "";

		if(strpos($product_ssn, "-"))
		{
			list($product_ssn_date, $product_ssn_numbers) = explode("-", $product_ssn);

			if(strlen($product_ssn_numbers) > 4)
			{
				$out = sprintf(__("Please enter a Social Security Number according to the format YYMMDDXXXX with only ten digits. You entered a number with %d digits.", 'lang_webshop'), strlen($product_ssn));

				if(IS_SUPER_ADMIN)
				{
					$out .= " (".$product_ssn." -> ".strlen($product_ssn).")";
				}
			}

			else
			{
				$product_ssn = $product_ssn_date.$product_ssn_numbers;
			}
		}

		if(strlen($product_ssn) > 12)
		{
			$out = sprintf(__("Please enter a Social Security Number according to the format YYMMDDXXXX with only ten digits. You entered a number with %d digits.", 'lang_webshop'), strlen($product_ssn));

			if(IS_SUPER_ADMIN)
			{
				$out .= " (".$product_ssn." -> ".strlen($product_ssn).")";
			}
		}

		if(strlen($product_ssn) > 10)
		{
			if(substr($product_ssn, 0, 4) >= date("Y"))
			{
				$out = sprintf(__("Please enter a Social Security Number with a birth year that is in the past.", 'lang_webshop'), strlen($product_ssn));

				if(IS_SUPER_ADMIN)
				{
					$out .= " (".$product_ssn." -> ".strlen($product_ssn).")";
				}
			}

			else if(substr($product_ssn, 0, 2) >= 19)
			{
				$product_ssn = substr($product_ssn, 2);
			}

			else
			{
				$out = sprintf(__("Please enter a Social Security Number according to the format YYMMDDXXXX with only ten digits. You entered a number with %d digits.", 'lang_webshop'), strlen($product_ssn));

				if(IS_SUPER_ADMIN)
				{
					$out .= " (".$product_ssn." -> ".strlen($product_ssn).")";
				}
			}
		}

		$product_ssn_year = substr($product_ssn, 0, 2);
		$product_ssn_date = ($product_ssn_year >= date("y") ? "19" : "20").substr($product_ssn, 0, 6);

		$personal_numbers = substr($product_ssn, 0, 9);
		$check_number = substr($product_ssn, 9, 1);

		/*if($out == '' && strlen($product_ssn) != 10)
		{
			$out = sprintf(__("Please enter a Social Security Number according to the format YYMMDDXXXX with only ten digits. You entered a number with %d digits.", 'lang_webshop'), strlen($product_ssn));

			if(IS_SUPER_ADMIN)
			{
				$out .= " (".$product_ssn." -> ".strlen($product_ssn).")";
			}
		}*/

		if($out == '' && !ctype_digit($product_ssn))
		{
			$out = __("Please enter a Social Security Number with only digits in it", 'lang_webshop');

			if(IS_SUPER_ADMIN)
			{
				$out .= " (".($product_ssn != '' ? $product_ssn : "<em>".__("empty", 'lang_webshop')."</em>").")";
			}
		}

		if($out == '' && $product_ssn_date != date("Ymd", strtotime($product_ssn_date)))
		{
			$out = __("Please enter a Social Security Number with a correct YYMMDD", 'lang_webshop');

			if(IS_SUPER_ADMIN)
			{
				$out .= " (".$product_ssn." -> ".$product_ssn_date." != ".date("Ymd", strtotime($product_ssn_date)).")";
			}
		}

		if($out == '' && $check_number != $this->calculate_ssn_check_number($personal_numbers))
		{
			$out = __("Please enter a Social Security Number with the correct last check number", 'lang_webshop');

			if(IS_SUPER_ADMIN)
			{
				$out .= " (".$product_ssn." -> ".$check_number." != ".$this->calculate_ssn_check_number($personal_numbers).")";
			}
		}

		if($out != '')
		{
			global $product_title_temp;

			if($product_title_temp != '')
			{
				$out .= " (".$product_title_temp.")";
			}
		}

		return $out;
	}

	function get_order_url($post_id)
	{
		$obj_encryption = new mf_encryption(__CLASS__);

		$post_url = get_the_permalink($post_id);

		return $post_url.(strpos($post_url, "?") ? "&" : "?")."order_key=".$obj_encryption->encrypt($post_id, md5(AUTH_KEY));
	}

	function send_confirmation_buyer($data)
	{
		$mail_to = $this->order_details['contact_email'];
		$mail_subject = ($this->order_details['first_name'] != '' ? sprintf(__("Thanks for your order, %s!", 'lang_webshop'), $this->order_details['first_name']) : __("Thanks for your order!", 'lang_webshop'));
		//$mail_content = sprintf(__("Go to %s to see your order. As long as the order is open, and not finalized, you can add to the order and change your information through this link.", 'lang_webshop'), $data['return_url']);
		$mail_content = sprintf(__("Thank you for your order! If you want to make changes, go to %s", 'lang_webshop'), $data['return_url']);

		$sent = send_email(array('to' => $mail_to, 'subject' => $mail_subject, 'content' => $mail_content));

		if($sent)
		{
			update_post_meta($data['post_id'], $this->meta_prefix.'order_confirmation_buyer_sent', date("Y-m-d H:i:s"));

			//echo "<p>Sent: ".$mail_to.", ".$mail_subject.", ".$mail_content."</p>";
		}

		else
		{
			//echo "<p>NOT sent: ".$mail_to.", ".$mail_subject.", ".$mail_content."<p>";

			if(get_option('setting_webshop_order_confirmation_buyer_sms') == 'yes' && is_plugin_active("mf_sms/index.php"))
			{
				global $obj_sms;

				if(!isset($obj_sms))
				{
					$obj_sms = new mf_sms();
				}

				$setting_sms_senders = get_option('setting_sms_senders');

				if($setting_sms_senders != '')
				{
					foreach(array_map('trim', explode(",", $setting_sms_senders)) as $sender)
					{
						if($sender != '')
						{
							$sms_from = $obj_sms->shorten_sender_name($sender);
							break;
						}
					}
				}

				else
				{
					$sms_from = get_the_author_meta('profile_phone', get_current_user_id());

					if($sms_from == '')
					{
						$sms_from = get_user_meta(get_current_user_id(), 'meta_sms_phone', true);
					}
				}

				$sms_to = $this->order_details['contact_phone'];
				$sms_text = $mail_content;

				list($json_output['success'], $json_output['message']) = $obj_sms->send_sms(array('from' => $sms_from, 'to' => $sms_to, 'text' => $sms_text));

				if($json_output['success'])
				{
					update_post_meta($data['post_id'], $this->meta_prefix.'order_confirmation_buyer_sent', date("Y-m-d H:i:s"));

					//echo "<p>Sent: ".$sms_from." -> ".$sms_to.", ".$sms_text."</p>";
				}

				else
				{
					//echo "<p>NOT sent: ".$sms_from." -> ".$sms_to.", ".$sms_text." (".var_export($data, true)." -> ".var_export($this->order_details, true).")</p>";
				}
			}
		}
	}

	function save_payment_success($data)
	{
		if(!isset($data['payment_method_id'])){		$data['payment_method_id'] = '';}

		$setting_webshop_tax_display = get_option('setting_webshop_tax_display', 'yes');

		//$post_title = "#".$data['post_id']." ";
		$post_title = "";

		$obj_encryption = new mf_encryption(__CLASS__);
		$this->order_details = [];

		foreach($this->arr_meta_keys as $meta_key)
		{
			$this->order_details[$meta_key] = get_post_meta($data['post_id'], $this->meta_prefix.$meta_key, true);

			if($this->order_details[$meta_key] != '')
			{
				$this->order_details[$meta_key] = $obj_encryption->decrypt($this->order_details[$meta_key], md5($this->order_cart_hash));
			}
		}

		if($this->order_details['first_name'] != '' || $this->order_details['last_name'] != '')
		{
			$post_title .= $this->order_details['first_name']." ".$this->order_details['last_name'];
		}

		$post_data = array(
			'ID' => $data['post_id'],
			'post_title' => $post_title,
			'post_status' => 'publish',
			'meta_input' => array(
				$this->meta_prefix.'payment_method_id' => $data['payment_method_id'],
				//$this->meta_prefix.'payment_method' => ($data['test_mode'] != 'no' ? $data['payment_method'].'_test' : $data['payment_method']), // This will save stripe_test_test
				$this->meta_prefix.'payment_method' => $data['payment_method'],
				$this->meta_prefix.'test_mode' => $data['test_mode'],
				$this->meta_prefix.'order_status' => $data['order_status'],
				$this->meta_prefix.'shipping_cost' => $data['arr_cart_data']['response_webshop_cart']['shipping_cost_raw'],
				$this->meta_prefix.'invoice_cost' => $data['arr_cart_data']['response_webshop_cart']['invoice_cost_raw'],
				$this->meta_prefix.'total_sum' => $data['arr_cart_data']['response_webshop_cart']['total_sum_raw'],
				$this->meta_prefix.'total_tax' => $data['arr_cart_data']['response_webshop_cart']['total_tax_raw'],
				$this->meta_prefix.'paid_currency' => $data['setting_webshop_currency'],
				$this->meta_prefix.'paid_tax_display' => $setting_webshop_tax_display,
			),
		);

		if(wp_update_post($post_data) > 0)
		{
			if($data['test_mode'] == 'no')
			{
				$stock_post_name = $this->get_post_name_for_type('stock');

				if($stock_post_name != '')
				{
					$arr_products = $data['arr_cart_data']['response_webshop_cart']['products'];

					foreach($arr_products as $key => $arr_product)
					{
						$product_stock = get_post_meta($arr_product['id'], $this->meta_prefix.$stock_post_name, true);

						if($product_stock != '' && $arr_product['amount'] > 0)
						{
							update_post_meta($arr_product['id'], $this->meta_prefix.$stock_post_name, ($product_stock - $arr_product['amount']));
						}
					}
				}
			}
		}

		else
		{
			do_log(__FUNCTION__.": The payment was successful but the order was not updated correctly (".var_export($post_data, true).")");
		}

		$data['return_url'] = $this->get_order_url($data['post_id']);

		if(get_option('setting_webshop_order_confirmation_buyer') == 'yes')
		{
			$this->send_confirmation_buyer($data);
		}

		if(get_option('setting_webshop_order_confirmation_admin') == 'yes')
		{
			$setting_webshop_order_confirmation_email = get_option_or_Default('setting_webshop_order_confirmation_email', get_bloginfo('admin_email'));

			if($data['test_mode'] != 'no')
			{
				$mail_subject = __("A TEST order has been placed", 'lang_webshop');
				$mail_content = sprintf(__("Go to %s to see the order. But be aware that it is only a TEST order.", 'lang_webshop'), $data['return_url']);
			}

			else
			{
				$mail_subject = __("An order has been placed", 'lang_webshop');
				$mail_content = sprintf(__("Go to %s to see the order", 'lang_webshop'), $data['return_url']);
			}

			$sent = send_email(array('to' => $setting_webshop_order_confirmation_email, 'subject' => $mail_subject, 'content' => $mail_content));
		}

		return $data['return_url'];
	}

	function get_checkout_information()
	{
		$arr_out = array(
			'first_name' => array(
				'type' => 'text',
				'name' => __("First Name", 'lang_webshop'),
				'xtra' => " data-fetch_info='first_name' required",
			),
			'last_name' => array(
				'type' => 'text',
				'name' => __("Last Name", 'lang_webshop'),
				'xtra' => " data-fetch_info='last_name' required",
			),
			'email' => array(
				'type' => 'email',
				'name' => __("E-mail", 'lang_webshop'),
				'xtra' => " data-fetch_info='email' required",
			),
			'phone' => array(
				'type' => 'tel',
				'name' => __("Phone", 'lang_webshop'),
				'xtra' => " data-fetch_info='telno' required",
			),
		);

		$arr_out = apply_filters('filter_checkout_information', $arr_out);

		return $arr_out;
	}

	function get_checkout_information_for_select($data = array())
	{
		if(!isset($data['add_choose_here'])){	$data['add_choose_here'] = (isset($data['choose_here_text']));}
		if(!isset($data['choose_here_text'])){	$data['choose_here_text'] = __("Choose Here", 'lang_webshop');}
		if(!isset($data['exclude'])){			$data['exclude'] = '';}

		$arr_data = [];

		if($data['add_choose_here'] == true)
		{
			$arr_data[''] = "-- ".$data['choose_here_text']." --";
		}

		$arr_out = $this->get_checkout_information();

		foreach($arr_out as $key => $arr_value)
		{
			switch($data['exclude'])
			{
				case 'required':
					if(!isset($arr_value['xtra']) || strpos($arr_value['xtra'], 'required') === false)
					{
						$arr_data[$key] = $arr_value['name'];
					}
				break;

				default:
					$arr_data[$key] = $arr_value['name'];
				break;
			}
		}

		return $arr_data;
	}

	function get_order_products()
	{
		global $wpdb, $obj_base;

		if(!($this->order_cart_hash != ''))
		{
			$this->order_cart_hash = $this->get_cookie();
		}

		$arr_products = [];

		$result = $obj_base->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

		foreach($result as $r)
		{
			$arr_products = get_post_meta_or_default($r->ID, $this->meta_prefix.'products', true, []);
		}

		return $arr_products;
	}

	function get_cart_values($product_id)
	{
		global $wpdb;

		$out = array(
			'is_visible' => true,
			'is_allowed_to_buy' => false,
			'is_allowed_to_buy_reason' => __("There are no more left in stock", 'lang_webshop'),
			'product_stock_max' => 0,
			'product_cart_max' => 0,
			'product_in_cart' => 0,
			'product_amount_left' => 100,
		);

		$this->order_cart_hash = $this->get_cookie();

		$out['product_in_cart'] = $this->get_product_in_cart($product_id);

		$cart_max_post_name = $this->get_post_name_for_type('cart_max');

		if($cart_max_post_name != '')
		{
			$out['product_cart_max'] = get_post_meta_or_default($product_id, $this->meta_prefix.$cart_max_post_name, true, 0);
		}

		$stock_post_name = $this->get_post_name_for_type('stock');

		if($stock_post_name != '')
		{
			$out['product_stock_max'] = get_post_meta($product_id, $this->meta_prefix.$stock_post_name, true);

			if($out['product_stock_max'] != '')
			{
				$out['product_amount_left'] = ($out['product_stock_max'] - $this->get_amount_in_carts($product_id));
			}
		}

		if($out['product_amount_left'] > 0)
		{
			$out['is_allowed_to_buy'] = (($out['product_cart_max'] <= 0 || $out['product_cart_max'] > $out['product_in_cart']));

			if($out['is_allowed_to_buy'] == false)
			{
				$out['is_allowed_to_buy_reason'] = __("You have reached the maximum amount in your cart", 'lang_webshop');
			}
		}

		if($out['is_allowed_to_buy'] == true)
		{
			$product_parent = get_post_field('post_parent', $product_id);

			if($product_parent > 0)
			{
				$out['is_visible'] = false;
				$out['is_allowed_to_buy'] = false;
				$out['is_allowed_to_buy_reason'] = sprintf(__("You have to buy %s first", 'lang_webshop'), get_the_title($product_parent));

				$arr_products = $this->get_order_products();

				if(is_array($arr_products) && count($arr_products) > 0)
				{
					foreach($arr_products as $key => $arr_product)
					{
						if($arr_product['id'] == $product_parent)
						{
							$out['is_visible'] = true;
							$out['is_allowed_to_buy'] = true;
							break;
						}
					}
				}
			}
		}

		return $out;
	}

	function get_product_variations($data)
	{
		global $wpdb;

		if(!isset($data['add_choose_here'])){		$data['add_choose_here'] = true;}
		if(!isset($data['limit'])){					$data['limit'] = 0;}

		$arr_data = [];

		$query_limit = "";

		if($data['limit'] > 0)
		{
			$query_limit = " LIMIT 0, ".esc_sql($data['limit']);
		}

		$result = $wpdb->get_results($wpdb->prepare("SELECT posts_product.ID AS product_id, posts_product.post_title AS product_title, posts_variation.ID AS variation_id FROM ".$wpdb->posts." AS posts_product INNER JOIN ".$wpdb->postmeta." AS post_meta_product ON posts_product.ID = post_meta_product.post_id INNER JOIN ".$wpdb->posts." AS posts_variation ON post_meta_product.meta_value = posts_variation.ID WHERE posts_product.post_type = %s AND posts_product.post_status = %s AND posts_product.post_parent = '%d' AND meta_key = %s ORDER BY posts_variation.menu_order ASC, posts_product.menu_order ASC".$query_limit, $this->post_type_products, 'publish', $data['product_id'], $this->meta_prefix.'variation')); // GROUP BY ID

		foreach($result as $r)
		{
			$product_id = $r->product_id;
			$product_title = $r->product_title;
			$variation_id = $r->variation_id;

			if(!isset($arr_data[$variation_id]))
			{
				$arr_data[$variation_id] = [];

				if($data['add_choose_here'] == true)
				{
					$arr_data[$variation_id][''] = "-- ".__("Choose Here", 'lang_webshop')." --";
				}
			}

			$arr_data[$variation_id][$product_id] = $product_title;
		}

		return $arr_data;
	}

	function get_variations_text($arr_product)
	{
		$arr_out = [];

		if(isset($arr_product['variations']) && is_array($arr_product['variations']) && count($arr_product['variations']) > 0)
		{
			$arr_all_variations = $this->get_product_variations(['product_id' => $arr_product['id']]);

			foreach($arr_product['variations'] as $variation_id => $variation_value)
			{
				$variation_label = get_the_title($variation_id);

				// Try to turn the saved value into its display text
				if(isset($arr_all_variations[$variation_id][$variation_value]))
				{
					$variation_value_text = $arr_all_variations[$variation_id][$variation_value];
				}

				else
				{
					$variation_value_text = $variation_value;
				}

				$arr_out[] = $variation_label.": ".$variation_value_text;
			}
		}

		return implode(", ", $arr_out);
	}

	function get_webshop_cart($json_output, $order_id = 0)
	{
		global $wpdb;

		//$json_output['debug'] = $order_id." | ".$this->order_cart_hash." | ".$this->cookie_name." = ".$this->cookie_value." | ".isset($_COOKIE[$this->cookie_name]);

		if($order_id > 0)
		{
			$this->order_cart_hash = $order_id;
		}

		else if($this->order_cart_hash == '')
		{
			$this->order_cart_hash = $this->get_cookie();
		}

		if($this->order_cart_hash != '')
		{
			$arr_products = [];
			$product_increment = $total_sum = $total_tax = 0;

			$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_parent, post_modified FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

			foreach($result as $r)
			{
				$order_id = $r->ID;
				$order_parent = $r->post_parent;
				$order_modified = $r->post_modified;

				if($order_parent > 0)
				{
					$arr_products_parents = get_post_meta($order_parent, $this->meta_prefix.'products', true);

					// Get all sibling products aswell...

					if(is_array($arr_products_parents))
					{
						foreach($arr_products_parents as $key => $arr_product)
						{
							$arr_products[$product_increment] = $arr_product;
							$arr_products[$product_increment]['is_editable'] = false;

							$product_increment++;
						}
					}
				}

				$arr_products_child = get_post_meta($order_id, $this->meta_prefix.'products', true);

				if(is_array($arr_products_child))
				{
					foreach($arr_products_child as $key => $arr_product)
					{
						$arr_products[$product_increment] = $arr_product;
						$arr_products[$product_increment]['is_editable'] = true;

						$product_increment++;
					}
				}
			}

			if(is_array($arr_products))
			{
				$arr_checkout_fields = [];

				$has_physical_product = false;

				$product_type_post_name = $this->get_post_name_for_type('product_type');

				foreach($arr_products as $key => $arr_product)
				{
					$arr_cart_values = $this->get_cart_values($arr_product['id']);

					$product_amount_max = ($arr_product['amount'] + $arr_cart_values['product_amount_left']);

					if($arr_cart_values['product_cart_max'] > 0 && $arr_cart_values['product_cart_max'] < $product_amount_max)
					{
						$product_amount_max = $arr_cart_values['product_cart_max'];
					}

					if($has_physical_product == false && $product_type_post_name != '')
					{
						$product_type = get_post_meta($arr_product['id'], $this->meta_prefix.$product_type_post_name, true);

						if($product_type == 'physical')
						{
							$has_physical_product = true;
						}
					}

					if($arr_product['is_editable'] == true)
					{
						$total_sum += $this->display_price(array('price' => ($arr_product['price'] * $arr_product['amount']), 'suffix' => false));
						$total_tax += $this->get_tax(array('price' => ($arr_product['price'] * $arr_product['amount']), 'suffix' => false));
					}

					$product_title = get_the_title($arr_product['id']);
					$product_variations_text = $this->get_variations_text($arr_product);

					$arr_products[$key]['product_title'] = $product_title;
					$arr_products[$key]['product_variations'] = $product_variations_text;

					$arr_products[$key]['product_url'] = get_the_permalink($arr_product['id']);
					$arr_products[$key]['product_amount_max'] = $product_amount_max;
					$arr_products[$key]['product_time_limit'] = ($arr_cart_values['product_stock_max'] > 0 ? ($this->product_time_limit - time_between_dates(array('start' => $order_modified, 'end' => current_time('mysql'), 'type' => 'ceil', 'return' => 'minutes'))) : 0);
					$arr_products[$key]['product_tax'] = $this->get_tax(array('price' => $arr_product['price'], 'suffix' => true));
					$arr_products[$key]['product_total'] = $this->display_price(array('price' => $arr_product['price'] * $arr_product['amount']));
					$arr_products[$key]['price'] = $this->display_price(array('price' => $arr_product['price']));

					$arr_product_checkout_information = get_post_meta($arr_product['id'], $this->meta_prefix.'product_checkout_information', false);

					if(is_array($arr_product_checkout_information) && count($arr_product_checkout_information) > 0)
					{
						$arr_checkout_information = $this->get_checkout_information();

						for($i = 0; $i < $arr_product['amount']; $i++)
						{
							foreach($arr_product_checkout_information as $checkout_name)
							{
								$meta_key = $checkout_name.'_'.$arr_product['id'].'_'.$i;

								$order_detail = "";

								if($order_parent > 0)
								{
									$order_detail_temp = get_post_meta($order_parent, $this->meta_prefix.'checkout_name_'.$meta_key, true);

									if($order_detail_temp != '')
									{
										$order_detail = $order_detail_temp;
									}
								}

								$order_detail_temp = get_post_meta($order_id, $this->meta_prefix.'checkout_name_'.$meta_key, true);

								if($order_detail_temp != '')
								{
									$order_detail = $order_detail_temp;
								}

								$arr_checkout_fields[] = array(
									'product_id' => $arr_product['id'],
									'product_title' => esc_html($arr_products[$key]['product_title']),
									'product_number' => $i,
									'checkout_type' => $arr_checkout_information[$checkout_name]['type'],
									'checkout_data' => (isset($arr_checkout_information[$checkout_name]['data']) ? $arr_checkout_information[$checkout_name]['data'] : []),
									'checkout_name' => $checkout_name,
									'checkout_label' => $arr_checkout_information[$checkout_name]['name'],
									'checkout_value' => $order_detail,
									'checkout_xtra' => (isset($arr_checkout_information[$checkout_name]['xtra']) ? $arr_checkout_information[$checkout_name]['xtra'] : ""),
								);
							}
						}
					}
				}

				$shipping_cost = 0;
				$shipping_comment = "";

				if($has_physical_product == true)
				{
					$setting_webshop_shipping_free_limit = get_option_or_default('setting_webshop_shipping_free_limit', 0);

					if($setting_webshop_shipping_free_limit == 0 || $total_sum < $setting_webshop_shipping_free_limit)
					{
						$shipping_cost = get_option_or_default('setting_webshop_shipping_cost', 0);

						if($shipping_cost > 0)
						{
							if($setting_webshop_shipping_free_limit > 0)
							{
								$shipping_comment = " (".sprintf(__("%s left to free shipping", 'lang_webshop'), $this->display_price(array('price' => abs($total_sum - $setting_webshop_shipping_free_limit), 'calculate' => false, 'suffix' => 'currency'))).")";
							}

							$total_sum += $this->display_price(array('price' => $shipping_cost, 'suffix' => false));
							$total_tax += $this->get_tax(array('price' => $shipping_cost, 'suffix' => false));
						}
					}
				}

				$setting_webshop_invoice_cost = get_option_or_default('setting_webshop_invoice_cost', 0);
				$setting_webshop_stripe_fee_percent = get_option_or_default('setting_webshop_stripe_fee_percent', 0);
				$setting_webshop_stripe_fee_currency = get_option_or_default('setting_webshop_stripe_fee_currency', 0);

				$json_output['success'] = true;
				$json_output['response_webshop_cart'] = array(
					'order_id' => $order_id,
					'order_number' => $this->order_cart_hash,
					'products' => $arr_products,
					'shipping_cost_raw' => $this->display_price(array('price' => $shipping_cost, 'calculate' => false, 'suffix' => false)),
					'shipping_cost' => $this->display_price(array('price' => $shipping_cost, 'calculate' => false)).$shipping_comment,
					'invoice_cost_raw' => $this->display_price(array('price' => $setting_webshop_invoice_cost, 'calculate' => false, 'suffix' => false)),
					'total_sum_invoice' => $this->display_price(array('price' => ($total_sum + $setting_webshop_invoice_cost), 'calculate' => false)),
					'total_sum_raw' => $this->display_price(array('price' => $total_sum, 'calculate' => false, 'suffix' => false)),
					'total_sum' => $this->display_price(array('price' => $total_sum, 'calculate' => false)),
					'total_sum_stripe_raw' => $this->display_price(array('price' => ($total_sum + ($total_sum * ($setting_webshop_stripe_fee_percent / 100)) + $setting_webshop_stripe_fee_currency), 'calculate' => false, 'suffix' => false)),
					'total_sum_stripe' => $this->display_price(array('price' => ($total_sum + ($total_sum * ($setting_webshop_stripe_fee_percent / 100)) + $setting_webshop_stripe_fee_currency), 'calculate' => false)),
					'total_tax_raw' => $this->display_price(array('price' => $total_tax, 'calculate' => false, 'suffix' => false)),
					'total_tax' => $this->display_price(array('price' => $total_tax, 'calculate' => false, 'suffix' => 'currency')),
					'checkout_fields' => $arr_checkout_fields,
				);
			}

			else
			{
				$json_output['error'] = __("Products are not in an array", 'lang_webshop');
			}
		}

		else
		{
			$json_output['error'] = __("I could not give you a cart hash", 'lang_webshop');
		}

		return $json_output;
	}

	function block_render_cart_callback($attributes)
	{
		global $wpdb, $error_text, $done_text, $notice_text;

		do_action('load_script_required');

		$arr_webshop_input_type = array('first_name', 'last_name', 'email', 'telno', 'address', 'co', 'zip', 'city', 'country');

		$plugin_include_url = plugin_dir_url(__FILE__);
		mf_enqueue_style('style_webshop_cart', $plugin_include_url."style_cart.css");
		mf_enqueue_script('script_webshop_cart_icon', $plugin_include_url."script_cart_icon.js", array(
			'ajax_url' => admin_url('admin-ajax.php'),
		));
		mf_enqueue_script('script_webshop_cart', $plugin_include_url."script_cart.js", array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'arr_webshop_input_type' => $arr_webshop_input_type,
			'unknown_label' => __("unknown", 'lang_webshop'),
		), array('jquery', 'underscore'));

		$setting_webshop_tax_display = get_option('setting_webshop_tax_display');
		$setting_webshop_shipping_cost = get_option_or_default('setting_webshop_shipping_cost', 0);

		$arr_header[] = __("Product", 'lang_webshop');
		$arr_header[] = __("Price", 'lang_webshop');

		if($setting_webshop_tax_display == 'yes')
		{
			$arr_header[] = __("Tax", 'lang_webshop');
		}

		$arr_header[] = __("Amount", 'lang_webshop');
		$arr_header[] = __("Subtotal", 'lang_webshop');
		$arr_header[] = "";

		//$obj_encryption = new mf_encryption(__CLASS__);
		//$this->order_details = [];

		/*foreach($this->arr_meta_keys as $meta_key)
		{
			$this->order_details[$meta_key] = check_var($meta_key);
		}*/

		if(isset($_POST['btnWebshopPaySwishManual']))
		{
			$payment_confirmed = check_var('payment_confirmed');

			if($payment_confirmed != 1)
			{
				$error_text = __("You have to pay with Swish first", 'lang_webshop');
			}

			else
			{
				$this->order_cart_hash = $this->get_cookie();

				$payment_method = 'swish_manual';
				$test_mode = 'no';

				$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);
				$setting_webshop_currency = get_option('setting_webshop_currency');

				$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

				if($wpdb->num_rows > 0)
				{
					foreach($result as $r)
					{
						$post_id = $r->ID;

						$return_url = $this->save_payment_success(array(
							'post_id' => $post_id,
							'payment_method' => $payment_method,
							'test_mode' => $test_mode,
							'order_status' => 'ordered',
							'arr_cart_data' => $arr_cart_data,
							'setting_webshop_currency' => $setting_webshop_currency,
						));

						mf_redirect($return_url);
					}
				}

				else
				{
					$error_text = __("I am sorry but I could not find an order to process", 'lang_webshop');
				}
			}
		}

		else if(IS_SUPER_ADMIN && isset($_POST['btnWebshopPayBankTransfer']))
		{
			$payment_confirmed = check_var('payment_confirmed');

			if($payment_confirmed != 1)
			{
				$error_text = __("You have to pay with Bank Transfer first", 'lang_webshop');
			}

			else
			{
				$this->order_cart_hash = $this->get_cookie();

				$payment_method = 'bank_transfer';
				$test_mode = 'no';

				$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);
				$setting_webshop_currency = get_option('setting_webshop_currency');

				$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

				if($wpdb->num_rows > 0)
				{
					foreach($result as $r)
					{
						$post_id = $r->ID;

						$return_url = $this->save_payment_success(array(
							'post_id' => $post_id,
							'payment_method' => $payment_method,
							'test_mode' => $test_mode,
							'order_status' => 'ordered',
							'arr_cart_data' => $arr_cart_data,
							'setting_webshop_currency' => $setting_webshop_currency,
						));

						mf_redirect($return_url);
					}
				}

				else
				{
					$error_text = __("I am sorry but I could not find an order to process", 'lang_webshop');
				}
			}
		}

		else if(isset($_POST['btnWebshopPayFree']))
		{
			$this->order_cart_hash = $this->get_cookie();

			$payment_method = 'save';
			$test_mode = 'no';

			$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);

			if($arr_cart_data['response_webshop_cart']['total_sum_raw'] > 0)
			{
				$error_text = __("I am sorry but you are not allowed to save an order with a cost", 'lang_webshop');
			}

			else
			{
				$setting_webshop_currency = get_option('setting_webshop_currency');

				$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

				if($wpdb->num_rows > 0)
				{
					foreach($result as $r)
					{
						$post_id = $r->ID;

						$return_url = $this->save_payment_success(array(
							'post_id' => $post_id,
							'payment_method' => $payment_method,
							'test_mode' => $test_mode,
							'order_status' => 'paid',
							'arr_cart_data' => $arr_cart_data,
							'setting_webshop_currency' => $setting_webshop_currency,
						));

						mf_redirect($return_url);
					}
				}

				else
				{
					$error_text = __("I am sorry but I could not find an order to process", 'lang_webshop');
				}
			}
		}

		else if(IS_SUPER_ADMIN && isset($_POST['btnWebshopPayManual']))
		{
			$this->order_cart_hash = $this->get_cookie();

			$payment_method = 'manual';
			$test_mode = 'no';

			$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);
			$setting_webshop_currency = get_option('setting_webshop_currency');

			$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

			if($wpdb->num_rows > 0)
			{
				foreach($result as $r)
				{
					$post_id = $r->ID;

					$return_url = $this->save_payment_success(array(
						'post_id' => $post_id,
						'payment_method' => $payment_method,
						'test_mode' => $test_mode,
						'order_status' => 'ordered',
						'arr_cart_data' => $arr_cart_data,
						'setting_webshop_currency' => $setting_webshop_currency,
					));

					mf_redirect($return_url);
				}
			}

			else
			{
				$error_text = __("I am sorry but I could not find an order to process", 'lang_webshop');
			}
		}

		else if(isset($_POST['btnWebshopPayQuote']))
		{
			$payment_ssn = check_var('payment_ssn');

			$ssn_error = $this->check_product_ssn($payment_ssn);

			if($ssn_error != '')
			{
				$error_text = $ssn_error;
			}

			else
			{
				$this->order_cart_hash = $this->get_cookie();

				$payment_method = 'quote';
				$test_mode = 'no';

				$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);
				$setting_webshop_currency = get_option('setting_webshop_currency');

				$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

				if($wpdb->num_rows > 0)
				{
					foreach($result as $r)
					{
						$post_id = $r->ID;

						$return_url = $this->save_payment_success(array(
							'post_id' => $post_id,
							'payment_method' => $payment_method,
							'test_mode' => $test_mode,
							'order_status' => 'quoted',
							'arr_cart_data' => $arr_cart_data,
							'setting_webshop_currency' => $setting_webshop_currency,
						));

						mf_redirect($return_url);
					}
				}

				else
				{
					$error_text = __("I am sorry but I could not find an order to process", 'lang_webshop');
				}
			}
		}

		else if(isset($_POST['btnWebshopPayInvoice']))
		{
			$payment_ssn = check_var('payment_ssn');

			$ssn_error = $this->check_product_ssn($payment_ssn);

			if($ssn_error != '')
			{
				$error_text = $ssn_error;
			}

			else
			{
				$this->order_cart_hash = $this->get_cookie();

				$payment_method = 'invoice';
				$test_mode = 'no';

				$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);
				$setting_webshop_currency = get_option('setting_webshop_currency');

				$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

				if($wpdb->num_rows > 0)
				{
					foreach($result as $r)
					{
						$post_id = $r->ID;

						$return_url = $this->save_payment_success(array(
							'post_id' => $post_id,
							'payment_method' => $payment_method,
							'test_mode' => $test_mode,
							'order_status' => 'ordered',
							'arr_cart_data' => $arr_cart_data,
							'setting_webshop_currency' => $setting_webshop_currency,
						));

						mf_redirect($return_url);
					}
				}

				else
				{
					$error_text = __("I am sorry but I could not find an order to process", 'lang_webshop');
				}
			}
		}

		$out = "<div".parse_block_attributes(array('class' => "widget webshop_cart", 'attributes' => $attributes)).">
			<table".apply_filters('get_table_attr', "", ['class' => ["cart_products", "mf_form"]]).">"
				.show_table_header($arr_header)
				."<tbody>
					<tr>
						<td colspan='".count($arr_header)."' class='loading'>".apply_filters('get_loading_animation', '', ['class' => "fa-3x"])."</td>
					</tr>
				</tbody>
			</table>";

			$out .= "<div".apply_filters('get_flex_flow', "", ['class' => ['cart_summary', 'hide']]).">
				<div class='cart_summary_info'>
					<div class='cart_summary_info_sticky'>";

						do_action('load_notification');

						$out .= "<div class='cart_countdown hide notification'>
							<div class='notice notice-warning'>
								<p>".sprintf(__("You have %s left to complete the purchase. If you change the content of your cart or update your information, the counter will restart.", 'lang_webshop'), "<span></span>")."</p>
							</div>
						</div>";

						$out .= "<div class='cart_totals'>
							<h3>".__("Summary", 'lang_webshop')."</h3>
							<table".apply_filters('get_table_attr', "").">
								<tbody>";

									if($setting_webshop_shipping_cost > 0)
									{
										$out .= "<tr>
											<td>".__("Shipping Cost", 'lang_webshop')."</td>
											<td class='shipping_cost'></td>
										</tr>";
									}

									$out .= "<tr>
										<td>".__("Total", 'lang_webshop')."</td>
										<td class='total_sum'></td>
									</tr>";

									if(get_option('setting_webshop_tax_display') == 'yes')
									{
										$out .= "<tr>
											<td>".__("Tax", 'lang_webshop')."</td>
											<td class='total_tax'></td>
										</tr>";
									}

								$out .= "</tbody>
							</table>
						</div>";

						$post_id_search = apply_filters('get_block_search', 0, 'mf/webshopsearch');

						if($post_id_search > 0)
						{
							$out .= "<br>
							<div class='is-layout-flex wp-block-buttons-is-layout-flex'>
								<div class='wp-block-button'>
									<a href='".get_the_permalink($post_id_search)."' class='wp-block-button__link'>".__("Continue Shopping", 'lang_webshop')."</a>
								</div>
							</div>";
						}

					$out .= "</div>
				</div>";

				do_action('get_form_radio_multiple');

				$out .= "<div class='proceed_to_checkout'>"
					."<form".apply_filters('get_form_attr', " action='#'").">
						<div class='order_details'>
							<h3>".__("Information", 'lang_webshop')."</h3>" //Complete Your Purchase
							.get_notification(array('add_container' => true))
							."<div".apply_filters('get_flex_flow', "").">"
								.show_textfield(array('name' => 'first_name', 'text' => __("First Name", 'lang_webshop'), 'xtra' => " data-fetch_info='first_name'", 'required' => true))
								.show_textfield(array('name' => 'last_name', 'text' => __("Last Name", 'lang_webshop'), 'xtra' => " data-fetch_info='last_name'", 'required' => true))
							."</div>"
							."<div".apply_filters('get_flex_flow', "").">"
								.show_textfield(array('name' => 'contact_email', 'text' => __("E-mail", 'lang_webshop'), 'xtra' => " data-fetch_info='email'", 'required' => true))
								.show_textfield(array('name' => 'contact_phone', 'text' => __("Phone Number", 'lang_webshop'), 'xtra' => " data-fetch_info='telno'"))
							."</div>"
							.show_textfield(array('name' => 'address_street', 'text' => __("Address", 'lang_webshop'), 'xtra' => " data-fetch_info='address'", 'required' => true))
							//.show_textfield(array('name' => 'address_co', 'text' => __("C/O", 'lang_webshop'), 'xtra' => " data-fetch_info='co'"))
							."<div".apply_filters('get_flex_flow', "").">"
								.show_textfield(array('type' => 'number', 'name' => 'address_zip', 'text' => __("Zip Code", 'lang_webshop'), 'xtra' => " data-fetch_info='zip'", 'required' => true))
								.show_textfield(array('name' => 'address_city', 'text' => __("City", 'lang_webshop'), 'xtra' => " data-fetch_info='city'", 'required' => true))
							."</div>"
							//.show_select(array('data' => $this->get_countries_for_select(), 'name' => 'address_country', 'text' => __("Country", 'lang_webshop'), 'xtra' => " data-fetch_info='country'"))
							."<div class='checkout_fields hide'>
								<h3>".__("More Information", 'lang_webshop')."</h3>
								<div></div>
							</div>"
							.input_hidden(array('name' => 'action', 'value' => 'api_webshop_order_update'))
						."</div>
						<div class='order_payment'>";

							$setting_webshop_payment_alternatives = get_option_or_default('setting_webshop_payment_alternatives', []);
							$count_temp = count($setting_webshop_payment_alternatives);

							$setting_webshop_prefered_payment_alternative = get_option('setting_webshop_prefered_payment_alternative');

							if($count_temp == 1)
							{
								$out .= "<h3>".__("Payment Alternative", 'lang_webshop')."</h3>";
							}

							else
							{
								$out .= "<h3>".__("Payment Alternatives", 'lang_webshop')."</h3>";
							}

							if($count_temp > 0)
							{
								$out .= "<p class='italic payment_require_information'>".__("The payment alterantives will be loaded as soon as you have entered all required fields.", 'lang_webshop')."</p>";

								$out .= "<div class='payment_alternatives payment_alternative_free hide'>"
									.get_toggler_container(array('type' => 'start', 'id' => 'save', 'text' => __("Order", 'lang_webshop'), 'is_open' => true))
										."<div".get_form_button_classes().">"
											.show_button(array('name' => 'btnWebshopPayFree', 'text' => __("Save", 'lang_webshop')))
										."</div>"
									.get_toggler_container(array('type' => 'end'))
								."</div>";

								if(in_array('swish_manual', $setting_webshop_payment_alternatives))
								{
									$setting_webshop_swish_company_number = get_option('setting_webshop_swish_company_number');

									if($setting_webshop_swish_company_number != '')
									{
										$setting_webshop_currency = get_option('setting_webshop_currency');
										$setting_webshop_swish_company_prefix = get_option('setting_webshop_swish_company_prefix');

										$swish_link = "https://app.swish.nu/1/p/sw/?sw=".$setting_webshop_swish_company_number."&amt=[total_sum]&cur=".$setting_webshop_currency."&msg=".($setting_webshop_swish_company_prefix != '' ? $setting_webshop_swish_company_prefix." " : "")."[order_id]-[order_number]&src=qr";

										$out .= "<div class='payment_alternatives hide'>"
											.get_toggler_container(array('type' => 'start', 'id' => 'swish_manual', 'text' => __("Swish", 'lang_webshop'), 'is_open' => ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'swish_manual'))) //." (".__("Manual", 'lang_webshop').")"
												."<p class='swish_manual_message italic'>".__("You need to enter your phone number above", 'lang_webshop')."</p>";

												$out .= "<div class='swish_manual_form hide'>";

													$step_number = 1;

													if(is_plugin_active("mf_qr_code/index.php"))
													{
														$out .= "<strong>".sprintf(__("%d. Open the Swish app and scan the QR code", 'lang_webshop'), $step_number)."</strong>
														<div class='swish_manual_qr_code'>".apply_filters('get_loading_animation', '')."</div>";

														$step_number++;
													}

													$out .= "<strong>".sprintf(__("%d. I am already on my phone", 'lang_webshop'), $step_number)."</strong>"
													."<p>".sprintf(__("Click to open the %sSwish app%s.", 'lang_webshop'), "<a href='".$swish_link."' rel='".$swish_link."' class='strong'>", "</a>")."</p>";

													$step_number++;

													$out .= "<div>
														<strong>".sprintf(__("%d. Confirm that you have paid", 'lang_webshop'), $step_number)."</strong>"
														.show_checkbox(array('name' => 'payment_confirmed', 'text' => __("I have paid according to the instructions above", 'lang_webshop'), 'value' => 1))
														."<div".get_form_button_classes().">"
															.show_button(array('name' => 'btnWebshopPaySwishManual', 'text' => sprintf(__("Order for %s", 'lang_webshop'), "<span class='total_sum'></span>"), 'xtra' => "disabled"))
														."</div>
													</div>";

												$out .= "</div>";

											$out .= get_toggler_container(array('type' => 'end'))
										."</div>";
									}
								}

								if(IS_SUPER_ADMIN && in_array('bank_transfer', $setting_webshop_payment_alternatives))
								{
									$setting_webshop_bank_transfer_number = get_option('setting_webshop_bank_transfer_number');

									if($setting_webshop_bank_transfer_number != '')
									{
										$out .= "<div class='payment_alternatives'>"
											.get_toggler_container(array('type' => 'start', 'id' => 'bank_transfer', 'text' => __("Bank Transfer Number", 'lang_webshop'), 'is_open' => ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'bank_transfer')))
												."<strong>".__("Confirm that you have paid", 'lang_webshop')."</strong>"
												.show_checkbox(array('name' => 'payment_confirmed', 'text' => sprintf(__("I have paid %s to %s with the message %s", 'lang_webshop'), "<span class='total_sum'></span>", "<span class='strong'>".$setting_webshop_bank_transfer_number."</span>", "<span class='order_number strong'></span>"), 'value' => 1))
												."<div".get_form_button_classes().">"
													.show_button(array('name' => 'btnWebshopPayBankTransfer', 'text' => sprintf(__("Order for %s", 'lang_webshop'), "<span class='total_sum'></span>"), 'xtra' => "disabled"))
												."</div>"
											.get_toggler_container(array('type' => 'end'))
										."</div>";
									}
								}

								if(IS_SUPER_ADMIN && in_array('manual', $setting_webshop_payment_alternatives))
								{
									$out .= "<div class='payment_alternatives hide'>"
										.get_toggler_container(array('type' => 'start', 'id' => 'manual', 'text' => __("Manual", 'lang_webshop'), 'is_open' => ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'manual')))
											."<div".get_form_button_classes().">"
												.show_button(array('name' => 'btnWebshopPayManual', 'text' => sprintf(__("Order for %s", 'lang_webshop'), "<span class='total_sum'></span>")))
											."</div>"
										.get_toggler_container(array('type' => 'end'))
									."</div>";
								}

								if(in_array('quote', $setting_webshop_payment_alternatives))
								{
									$out .= "<div class='payment_alternatives hide'>"
										.get_toggler_container(array('type' => 'start', 'id' => 'quote', 'text' => __("Quote", 'lang_webshop'), 'is_open' => ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'quote')))
											.show_textfield(array('name' => 'payment_ssn', 'text' => __("Corporate Identity Number", 'lang_webshop')." / ".__("Social Security Number", 'lang_webshop'), 'placeholder' => __("YYMMDDXXXX", 'lang_webshop'), 'value' => "", 'maxlength' => 10))
											."<div".get_form_button_classes().">"
												.show_button(array('name' => 'btnWebshopPayQuote', 'text' => sprintf(__("Request quote for %s", 'lang_webshop'), "<span class='total_sum'></span>"), 'xtra' => "disabled"))
											."</div>"
										.get_toggler_container(array('type' => 'end'))
									."</div>";
								}

								if(in_array('invoice', $setting_webshop_payment_alternatives))
								{
									$out .= "<div class='payment_alternatives hide'>"
										.get_toggler_container(array('type' => 'start', 'id' => 'invoice', 'text' => __("Invoice", 'lang_webshop'), 'is_open' => ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'invoice')))
											.show_textfield(array('name' => 'payment_ssn', 'text' => __("Corporate Identity Number", 'lang_webshop')." / ".__("Social Security Number", 'lang_webshop'), 'placeholder' => __("YYMMDDXXXX", 'lang_webshop'), 'value' => "", 'maxlength' => 10))
											."<div".get_form_button_classes().">"
												.show_button(array('name' => 'btnWebshopPayInvoice', 'text' => sprintf(__("Order for %s", 'lang_webshop'), "<span class='total_sum_invoice'></span>"), 'xtra' => "disabled"))
											."</div>"
										.get_toggler_container(array('type' => 'end'))
									."</div>";
								}
							}

							else
							{
								$out .= "<p class='italic'>".__("There are no payment alternatives", 'lang_webshop')."</p>";
							}

						$out .= "</div>
					</form>
					<div class='order_payment'>";

						$public_key = '';

						if(IS_SUPER_ADMIN && in_array('stripe_test', $setting_webshop_payment_alternatives))
						{
							$public_key = get_option('setting_webshop_stripe_public_key_test');
							$toggler_title = __("Card", 'lang_webshop')." (".__("Test", 'lang_webshop').")";
							$button_title = sprintf(__("Test Pay %s", 'lang_webshop'), "<span class='total_sum_stripe'></span>");
							$toggler_is_open = ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'stripe_test');
							$test_mode = 'yes';
						}

						else if(in_array('stripe', $setting_webshop_payment_alternatives))
						{
							$public_key = get_option('setting_webshop_stripe_public_key');
							$toggler_title = __("Card", 'lang_webshop');
							$button_title = sprintf(__("Pay %s", 'lang_webshop'), "<span class='total_sum_stripe'></span>");
							$toggler_is_open = ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'stripe');
							$test_mode = 'no';
						}

						if($public_key != '')
						{
							$str_stripe_fee_text = "";

							$setting_webshop_stripe_fee_percent = get_option('setting_webshop_stripe_fee_percent');
							$setting_webshop_stripe_fee_currency = get_option('setting_webshop_stripe_fee_currency');

							if($setting_webshop_stripe_fee_percent > 0)
							{
								$str_stripe_fee_text .= ($str_stripe_fee_text != '' ? " + " : "").$setting_webshop_stripe_fee_percent."%";
							}

							if($setting_webshop_stripe_fee_currency > 0)
							{
								$str_stripe_fee_text .= ($str_stripe_fee_text != '' ? " + " : "").$setting_webshop_stripe_fee_currency." ".get_option('setting_webshop_currency', 'SEK');
							}

							do_action('load_notification');

							$plugin_include_url = plugin_dir_url(__FILE__);
							mf_enqueue_script('script_webshop_stripe', $plugin_include_url."script_stripe.js", array(
								'public_key' => $public_key,
								'ajax_url' => admin_url('admin-ajax.php'),
								'loading_animation' => apply_filters('get_loading_animation', '', ['class' => '']),
								'test_mode' => $test_mode,
								'CLASS' => __CLASS__,
								'error_text' => __("Something went wrong. Please try again.", 'lang_webshop'),
							));

							$out .= "<div class='payment_alternatives hide'>"
								.get_toggler_container(array('type' => 'start', 'id' => 'card', 'text' => $toggler_title, 'is_open' => $toggler_is_open))
								."<script src='https://js.stripe.com/v3/'></script>
									<form id='form_stripe' class='mf_form'>
										<div class='notification hide'><div class='error'><p></p></div></div>
										<div class='card_details'></div>
										<div".apply_filters('get_flex_flow', "", ['class' => ['tight']]).">"
											."<div".get_form_button_classes().">"
												.show_button(array('text' => $button_title, 'xtra' => "disabled"));

												if($str_stripe_fee_text != '')
												{
													$out .= "<br><span class='italic'> ".sprintf(__("Incl. %s Payment Fee", 'lang_webshop'), $str_stripe_fee_text)."</span>";
												}

											$out .= "</div>";

											if($test_mode == 'yes')
											{
												$out .= "<div".get_form_button_classes("is-style-outline").">
													<a href='https://docs.stripe.com/testing#cards' class='wp-block-button__link'>".__("Test Card Numbers", 'lang_webshop')."</a>
												</div>";
											}

										$out .= "</div>
									</form>"
								.get_toggler_container(array('type' => 'end'))
							."</div>";
						}

						if((IS_SUPER_ADMIN || isset($_GET['callback'])) && in_array('swish', $setting_webshop_payment_alternatives))
						{
							$setting_webshop_swish_merchant_number = get_option('setting_webshop_swish_merchant_number');

							if($setting_webshop_swish_merchant_number != '')
							{
								$out .= "<div class='payment_alternatives hide'>"
									.get_toggler_container(array('type' => 'start', 'id' => 'swish', 'text' => __("Swish", 'lang_webshop'), 'is_open' => ($count_temp == 1 || $setting_webshop_prefered_payment_alternative == 'swish')));

										if(isset($_POST['btnWebshopPaySwish']))
										{
											$this->order_cart_hash = $this->get_cookie();

											//$base_callback_url = $_SERVER['HTTP_REFERER'];
											$base_callback_url = get_permalink();

											list($upload_path, $upload_url) = get_uploads_folder();

											$setting_webshop_swish_certificate_root_file = get_option('setting_webshop_swish_certificate_root_file');
											$setting_webshop_swish_certificate_file = get_option('setting_webshop_swish_certificate_file');
											$setting_webshop_swish_key_file = get_option('setting_webshop_swish_key_file');

											$setting_webshop_swish_certificate_root_file = str_replace($upload_url, $upload_path, $setting_webshop_swish_certificate_root_file);
											$setting_webshop_swish_certificate_file = str_replace($upload_url, $upload_path, $setting_webshop_swish_certificate_file);
											$setting_webshop_swish_key_file = str_replace($upload_url, $upload_path, $setting_webshop_swish_key_file);

											$post_id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

											if($post_id > 0)
											{
												$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);
												$total_sum = $arr_cart_data['response_webshop_cart']['total_sum_raw'];
												$setting_webshop_currency = get_option('setting_webshop_currency', 'SEK');

												$instruction_uuid = strtoupper(bin2hex(random_bytes(16)));

												//$action = "https://mss.cpc.getswish.net/swish-cpcapi/api/v1/paymentrequests/";
												//$action = "https://cpc.getswish.net/swish-cpcapi/api/v1/paymentrequests";
												$action = "https://cpc.getswish.net/swish-cpcapi/api/v2/paymentrequests/".$instruction_uuid;
												//$action = "https://cpc.getswish.net/swish-cpcapi/api/v2/paymentrequests/".$this->order_cart_hash;

												update_post_meta($post_id, $this->meta_prefix.'swish_instruction_uuid', $instruction_uuid);
												//do_log("Saved: ".$post_id.", ".$this->meta_prefix.'swish_instruction_uuid'." = ".$instruction_uuid);

												$post_data = array(
													'payeePaymentReference' => $instruction_uuid,
													'callbackUrl' => $base_callback_url.(strpos($base_callback_url, "?") ? "&" : "?")."callback",
													'payeeAlias' => $setting_webshop_swish_merchant_number,
													'amount' => (string)$total_sum,
													'currency' => $setting_webshop_currency,
													'message' => "Order ".$this->order_cart_hash,
												);

												$data = array(
													'url' => $action,
													'request' => 'put',
													'content_type' => "application/json",
													'catch_head' => true,
													'post_data' => json_encode($post_data),
													'ca_path' => $setting_webshop_swish_certificate_root_file,
													'ssl_cert_path' => $setting_webshop_swish_certificate_file,
													'ssl_key_path' => $setting_webshop_swish_key_file,
												);

												list($content, $headers) = get_url_content($data);

												//do_log("Swish PUT body: ".json_encode($post_data)." -> response: ".$content);

												//do_log("Swish: ".str_replace(array("\n", "\r"), "", var_export($data, true))." -> ".str_replace(array("\n", "\r"), "", var_export($headers, true))." -> ".str_replace(array("\n", "\r"), "", var_export($content, true)));

												switch($headers['http_code'])
												{
													case 200:
													case 201:
														//$out .= "Successful: ".var_export($arr_json, true)." (".var_export($headers, true).")";

														if(isset($headers['PaymentRequestToken']))
														{
															$token = $headers['PaymentRequestToken'];
															$callback = $base_callback_url.(strpos($base_callback_url, "?") ? "&" : "?")."check_payment_status=".urlencode($instruction_uuid);

															$action = "swish://paymentrequest?token=".$token."&callbackurl=".urlencode($callback);

															$out .= "<form method='post' action='".$action."'>
																<div".get_form_button_classes().">"
																	.show_button(array('text' => __("Open the App", 'lang_webshop')))
																."</div>
															</form>
															<script>
																jQuery(function($)
																{
																	setTimeout(function()
																	{
																		var el = $('#toggle_swish');

																		if(el.length)
																		{
																			el.closest('.payment_alternatives').removeClass('hide');

																			$('html, body').animate({scrollTop: el.offset().top - 40}, 800);
																		}
																	}, 1000);
																});
															</script>";
														}

														else
														{
															$error_text = __("I could not find a token in the answer", 'lang_webshop')." (".htmlspecialchars($content).")";

															$out .= get_notification();
														}
													break;

													default:
														$error_text = sprintf(__("I am sorry, but I did not get the correct answer from %s to proceed to payment. An admin has been notified about this.", 'lang_webshop'), "Swish");

														if(IS_SUPER_ADMIN)
														{
															$error_text .= " ("
																.var_export($headers, true)
																//." -> ".$headers['http_code']
																//.", root=".$setting_webshop_swish_certificate_root_file
																//.", cert=".$setting_webshop_swish_certificate_file
																//.", key=".$setting_webshop_swish_key_file
																//.", exists=".var_export(file_exists($setting_webshop_swish_certificate_root_file), true)
															.")";
														}

														else
														{
															do_log("Unsuccessful Swish payment: ".str_replace(array("\n", "\r"), "", var_export($data, true))." -> ".str_replace(array("\n", "\r"), "", var_export($headers, true))." -> ".str_replace(array("\n", "\r"), "", var_export($content, true)));
														}

														$out .= get_notification();
													break;
												}
											}

											else
											{
												$error_text = __("Something went wrong with the payment. I could not get the order for you.", 'lang_webshop');

												if(IS_SUPER_ADMIN)
												{
													$error_text .= " (".$wpdb->last_query.")";
												}

												$out .= get_notification();
											}
										}

										else if(isset($_GET['check_payment_status']))
										{
											$strPaymentStatus = '';
											$instruction_uuid = check_var('check_payment_status');

											if($instruction_uuid != '')
											{
												list($upload_path, $upload_url) = get_uploads_folder();

												$setting_webshop_swish_certificate_root_file = str_replace($upload_url, $upload_path, get_option('setting_webshop_swish_certificate_root_file'));
												$setting_webshop_swish_certificate_file = str_replace($upload_url, $upload_path, get_option('setting_webshop_swish_certificate_file'));
												$setting_webshop_swish_key_file = str_replace($upload_url, $upload_path, get_option('setting_webshop_swish_key_file'));

												$data = array(
													'url' => "https://cpc.getswish.net/swish-cpcapi/api/v2/paymentrequests/".$instruction_uuid,
													'request' => 'get',
													'content_type' => "application/json",
													'catch_head' => true,
													'ca_path' => $setting_webshop_swish_certificate_root_file,
													'ssl_cert_path' => $setting_webshop_swish_certificate_file,
													'ssl_key_path' => $setting_webshop_swish_key_file,
												);

												list($content, $headers) = get_url_content($data);

												if($headers['http_code'] == 200)
												{
													$arr_json = json_decode($content, true);

													switch($arr_json['status'])
													{
														case 'PAID':
															$strPaymentStatus = 'paid';
														break;

														case 'DECLINED':
															$strPaymentStatus = 'cancelled';
														break;

														case 'ERROR':
															$strPaymentStatus = 'failed';
														break;
													}
												}
											}

											switch($strPaymentStatus)
											{
												case 'paid':
													$done_text = __("Thank you for ordering!", 'lang_webshop');
												break;

												case 'cancelled':
													$error_text = __("You seam to have cancelled the order...", 'lang_webshop');
												break;

												case 'failed':
													$error_text = __("Something went wrong with the payment. An admin has been notified about this.", 'lang_webshop');
												break;

												default:
													$notice_text = __("There is not yet a status on your payment. Wait a moment...", 'lang_webshop');
												break;
											}

											$out .= get_notification();
										}

										/*else if(isset($_GET['callback']))
										{
											$response_request = $_REQUEST;
											$response_body = file_get_contents('php://input');

											$arr_json = json_decode($response_body, true);

											$instruction_uuid = (isset($arr_json['payeePaymentReference']) ? $arr_json['payeePaymentReference'] : '');

											$post_id = ($instruction_uuid != '' ? $wpdb->get_var($wpdb->prepare("SELECT post_id FROM ".$wpdb->postmeta." WHERE meta_key = %s AND meta_value = %s LIMIT 0, 1", $this->meta_prefix.'swish_instruction_uuid', $instruction_uuid)) : null);

											if(!$post_id)
											{
												do_log("Swish callback: no order found for instruction_uuid ".$instruction_uuid." (".$wpdb->last_query.")");
												http_response_code(404);
												exit;
											}

											$payment_method = 'swish';
											$test_mode = 'no';

											$arr_cart_data = $this->get_webshop_cart([], get_post_meta($post_id, $this->meta_prefix.'cart_hash', true));
											$setting_webshop_currency = get_option('setting_webshop_currency');

											$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $instruction_uuid, $this->post_type_orders, 'draft'));

											if($wpdb->num_rows > 0)
											{
												foreach($result as $r)
												{
													$post_id = $r->ID;

													$order_status = 'unknown';

													switch($arr_json['status'])
													{
														case 'DECLINED':
															$order_status = 'cancelled';
														break;

														case 'ERROR':
															$order_status = 'failed';
														break;

														case 'PAID':
															$total_sum = $arr_cart_data['response_webshop_cart']['total_sum_raw'];

															$order_status = ($arr_json['amount'] == $total_sum ? 'paid' : 'wrong_amount');
														break;

														default:
															$order_status = 'unknown';
															//do_log("Swish Status Unknown (".$arr_json['status']."): ".str_replace(array("\n", "\r"), "", var_export($response_request, true)).", ".str_replace(array("\n", "\r"), "", var_export($response_body, true)));
														break;
													}

													$return_url = $this->save_payment_success(array(
														'post_id' => $post_id,
														'payment_method' => $payment_method,
														'test_mode' => $test_mode,
														'order_status' => $order_status,
														'arr_cart_data' => $arr_cart_data,
														'setting_webshop_currency' => $setting_webshop_currency,
													));
												}

												http_response_code(200);
												exit;
											}

											else
											{
												http_response_code(404);
												exit;
											}
										}*/

										else if(isset($_GET['callback']))
										{
											$arr_json = json_decode(file_get_contents('php://input'), true);

											$instruction_uuid = (is_array($arr_json) && isset($arr_json['payeePaymentReference']) && is_string($arr_json['payeePaymentReference']) ? $arr_json['payeePaymentReference'] : '');

											if(!preg_match('/^[A-F0-9]{32}$/', $instruction_uuid))
											{
												http_response_code(400);
												exit;
											}

											$post_id = (int)$wpdb->get_var($wpdb->prepare("SELECT post_id FROM ".$wpdb->postmeta." WHERE meta_key = %s AND meta_value = %s LIMIT 0, 1", $this->meta_prefix.'swish_instruction_uuid', $instruction_uuid));

											if($post_id == 0 || get_post_type($post_id) != $this->post_type_orders || get_post_status($post_id) != 'draft')
											{
												do_log("Swish callback: no draft order found for instruction_uuid ".$instruction_uuid);
												http_response_code(404);
												exit;
											}

											list($upload_path, $upload_url) = get_uploads_folder();

											list($content, $headers) = get_url_content(array(
												'url' => "https://cpc.getswish.net/swish-cpcapi/api/v2/paymentrequests/".$instruction_uuid,
												'request' => 'get',
												'content_type' => "application/json",
												'catch_head' => true,
												'ca_path' => str_replace($upload_url, $upload_path, get_option('setting_webshop_swish_certificate_root_file')),
												'ssl_cert_path' => str_replace($upload_url, $upload_path, get_option('setting_webshop_swish_certificate_file')),
												'ssl_key_path' => str_replace($upload_url, $upload_path, get_option('setting_webshop_swish_key_file')),
											));

											if(!isset($headers['http_code']) || $headers['http_code'] != 200)
											{
												do_log("Swish callback: could not verify ".$instruction_uuid." with Swish (http ".(isset($headers['http_code']) ? $headers['http_code'] : '?').")");
												http_response_code(502);
												exit;
											}

											$arr_swish = json_decode($content, true);

											if(!is_array($arr_swish) || !isset($arr_swish['status']) || (isset($arr_swish['payeePaymentReference']) && $arr_swish['payeePaymentReference'] != $instruction_uuid))
											{
												http_response_code(502);
												exit;
											}

											$payment_method = 'swish';
											$test_mode = 'no';

											$this->order_cart_hash = get_post_meta($post_id, $this->meta_prefix.'cart_hash', true);

											$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);
											$setting_webshop_currency = get_option('setting_webshop_currency');

											switch($arr_swish['status'])
											{
												case 'PAID':
													$amount_ok = (isset($arr_swish['amount']) && (int)round((float)$arr_swish['amount'] * 100) === (int)round($arr_cart_data['response_webshop_cart']['total_sum_raw'] * 100));
													$currency_ok = (isset($arr_swish['currency']) && strtoupper($arr_swish['currency']) === strtoupper($setting_webshop_currency));

													$order_status = ($amount_ok && $currency_ok ? 'paid' : 'wrong_amount');
												break;

												case 'DECLINED':
													$order_status = 'cancelled';
												break;

												case 'ERROR':
													$order_status = 'failed';
												break;

												default:
													// CREATED or another non-final status. Nothing to save yet
													http_response_code(200);
													exit;
												break;
											}

											$this->save_payment_success(array(
												'post_id' => $post_id,
												'payment_method' => $payment_method,
												'test_mode' => $test_mode,
												'order_status' => $order_status,
												'arr_cart_data' => $arr_cart_data,
												'setting_webshop_currency' => $setting_webshop_currency,
											));

											http_response_code(200);
											exit;
										}

										else
										{
											$out .= "<form method='post' action=''>"
												."<div".get_form_button_classes().">"
													.show_button(array('name' => 'btnWebshopPaySwish', 'text' => sprintf(__("Pay %s", 'lang_webshop'), "<span class='total_sum'></span>")))
												."</div>"
											."</form>";
										}

									$out .= get_toggler_container(array('type' => 'end'))
								."</div>";
							}
						}

					$out .= "</div>
				</div>
			</div>"
			.$this->get_templates(array('type' => 'webshop_cart'))
		."</div>";

		return $out;
	}

	function block_render_more_images_callback($attributes)
	{
		global $post;

		$out = "";

		$arr_product_images = get_post_meta($post->ID, $this->meta_prefix.'product_image', false);

		if(is_array($arr_product_images) && count($arr_product_images) > 0)
		{
			do_action('load_lightbox');

			$plugin_include_url = plugin_dir_url(__FILE__);
			mf_enqueue_style('style_webshop_more_images', $plugin_include_url."style_more_images.css");

			$out .= "<div".parse_block_attributes(array('class' => "widget webshop_more_images", 'attributes' => $attributes)).">";

				foreach($arr_product_images as $image_id)
				{
					$image_url = $image_tag = "";

					$arr_image = wp_get_attachment_image_src($image_id, 'full');

					if(is_array($arr_image))
					{
						$image_url = $arr_image[0];
					}

					$image_tag = render_image_tag(array('id' => $image_id, 'size' => 'medium'));

					$out .= "<div class='image'>
						<a href='".$image_url."'>".$image_tag."</a>
					</div>";
				}

			$out .= "</div>";
		}

		return $out;
	}

	function get_product_in_cart($product_id)
	{
		global $wpdb;

		$out = 0;

		$this->order_cart_hash = $this->get_cookie(false);

		if($product_id > 0 && $this->order_cart_hash != '')
		{
			$arr_products = $this->get_order_products();

			foreach($arr_products as $key => $arr_product)
			{
				if($arr_product['id'] == $product_id)
				{
					$out = $arr_product['amount'];
					break;
				}
			}
		}

		return $out;
	}

	function get_amount_in_carts($product_id)
	{
		global $wpdb;

		$product_amount = 0;

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_modified > DATE_SUB(NOW(), INTERVAL 1 HOUR)", $this->post_type_orders, 'draft'));

		foreach($result as $r)
		{
			$arr_products = get_post_meta($r->ID, $this->meta_prefix.'products', true);

			if(is_array($arr_products))
			{
				foreach($arr_products as $key => $arr_product)
				{
					if($arr_product['id'] == $product_id)
					{
						$product_amount += $arr_product['amount'];
					}
				}
			}
		}

		return $product_amount;
	}

	function display_price($data)
	{
		if(!isset($data['calculate'])){	$data['calculate'] = true;}
		if(!isset($data['suffix'])){	$data['suffix'] = 'all';}

		if($data['calculate'] == true)
		{
			$setting_webshop_tax_enter = get_option('setting_webshop_tax_enter', 'yes');
			$setting_webshop_tax_display = get_option('setting_webshop_tax_display', 'yes');
			$setting_webshop_tax_rate = get_option('setting_webshop_tax_rate', 25);

			if($setting_webshop_tax_enter == 'no')
			{
				$data['price'] += ($data['price'] * ($setting_webshop_tax_rate / 100));
			}

			if($setting_webshop_tax_display == 'yes')
			{
				$data['price'] -= ($data['price'] - ($data['price'] / (1 + ($setting_webshop_tax_rate / 100))));
			}
		}

		$data['price'] = round($data['price'], 2);

		if($data['suffix'] != false)
		{
			if($data['suffix'] == 'currency' || $data['suffix'] == 'all')
			{
				$setting_webshop_currency = get_option('setting_webshop_currency', 'SEK');

				$data['price'] .= "&nbsp;".$setting_webshop_currency;
			}

			if($data['suffix'] == 'tax' || $data['suffix'] == 'all')
			{
				$setting_webshop_tax_display = get_option('setting_webshop_tax_display', 'yes');

				$data['price'] .= "&nbsp;".($setting_webshop_tax_display == 'yes' ? __("excl. tax", 'lang_webshop') : __("incl. tax", 'lang_webshop'));
			}
		}

		return $data['price'];
	}

	function get_product_time_limit($product_stock_max)
	{
		global $wpdb;

		$out = 0;

		$this->order_cart_hash = $this->get_cookie(false);

		if($this->order_cart_hash != '')
		{
			$result = $wpdb->get_results($wpdb->prepare("SELECT post_modified FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

			foreach($result as $r)
			{
				$order_modified = $r->post_modified;

				$out = ($product_stock_max > 0 ? ($this->product_time_limit - time_between_dates(array('start' => $order_modified, 'end' => current_time('mysql'), 'type' => 'floor', 'return' => 'minutes'))) : 0);
			}
		}

		return $out;
	}

	function block_render_buy_button_callback($attributes)
	{
		global $wpdb, $post;

		$out = "";

		$post_id_cart = apply_filters('get_block_search', 0, 'mf/webshopcart');

		if($post_id_cart > 0)
		{
			do_action('load_font_awesome');

			$plugin_include_url = plugin_dir_url(__FILE__);
			mf_enqueue_style('style_webshop_buy_button', $plugin_include_url."style_buy_button.css");
			mf_enqueue_script('script_webshop_buy_button', $plugin_include_url."script_buy_button.js", array(
				'ajax_url' => admin_url('admin-ajax.php'),
			));

			$product_id = $post->ID;

			$out .= "<div".parse_block_attributes(array('class' => "widget webshop_buy_button", 'attributes' => $attributes)).">";

				$product_price = 0;
				$price_post_name = $this->get_post_name_for_type('price');

				if($price_post_name != '')
				{
					$price_post_title = $wpdb->get_var($wpdb->prepare("SELECT post_title FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE post_type = %s AND post_status = %s AND post_password = '' AND meta_key = %s AND meta_value = %s GROUP BY ID LIMIT 0, 1", $this->post_type_document_type, 'publish', $this->meta_prefix.'document_type', 'price'));

					$product_price = get_post_meta($product_id, $this->meta_prefix.$price_post_name, true);

					if($product_price > 0)
					{
						$out .= "<p><strong>".$price_post_title.":</strong> ".$this->display_price(array('price' => $product_price, 'suffix' => true))."</p>";
					}
				}

				$arr_cart_values = $this->get_cart_values($product_id);

				$product_time_limit = $this->get_product_time_limit($arr_cart_values['product_stock_max']);

				//$out .= "<div class='is-layout-flex wp-block-buttons-is-layout-flex'>";

					if($product_price != '')
					{
						$out .= "<div class='wp-block-button cart_buttons'>";

							if($arr_cart_values['is_allowed_to_buy'])
							{
								$arr_variations = $this->get_product_variations(['product_id' => $product_id]);

								if(count($arr_variations) > 0)
								{
									$out .= "<form".apply_filters('get_form_attr', "", ['class' => ["add_variations_to_cart"]]).">";

										foreach($arr_variations as $variation_id => $arr_products)
										{
											$out .= show_select(array(
												'data' => $arr_products,
												'name' => 'variation_'.$variation_id,
												'text' => get_the_title($variation_id),
											));
										}

									$out .= "</form>";
								}

								$out .= "<a href='#' class='wp-block-button__link add_to_cart' rel='".$product_id."' title='".__("Add this to your cart", 'lang_webshop')."'><span>".__("Add", 'lang_webshop')."</span> <i class='fa fa-plus'></i></a>"; // //".apply_filters('get_css_icon', 'plus')."
							}

							else
							{
								$out .= "<a href='#' class='wp-block-button__link disabled' title='".$arr_cart_values['is_allowed_to_buy_reason']."'><i class='fa fa-plus'></i></a>"; //<span>".__("Add", 'lang_webshop')."</span> //".apply_filters('get_css_icon', 'plus')."
							}

							$out .= "<a href='".get_the_permalink($post_id_cart)."' class='wp-block-button__link in_cart".($arr_cart_values['product_in_cart'] > 0 ? "" : " hide")."' rel='nofollow' title='".__("Go to your cart", 'lang_webshop')."'>
								<span>".$arr_cart_values['product_in_cart']."</span><span>".__("in Cart", 'lang_webshop')."</span><i class='fa fa-check'></i>
							</a>"; //".apply_filters('get_css_icon', 'check')."

							if($product_time_limit > 0)
							{
								$out .= "<a href='#' class='wp-block-button__link has_time_limit".($arr_cart_values['product_in_cart'] > 0 ? "" : " hide")."' title='".sprintf(__("This is a product with a timelimit. It will be removed from your cart in %s minutes if you do not update your cart, update your information or go to checkout.", 'lang_webshop'), $product_time_limit)."'>
									<i class='fa fa-clock".($product_time_limit <= floor($this->product_time_limit / 2) ? " red" : "")."'></i>
								</a>";
							}

						$out .= "</div>";
					}

					$out .= "<div class='wp-block-button'>";

						$post_id_search = apply_filters('get_block_search', 0, 'mf/webshopsearch');

						if($post_id_search > 0)
						{
							$out .= "<a href='".get_the_permalink($post_id_search)."' class='wp-block-button__link'>".apply_filters('get_css_icon', 'chevron_left')." ".__("Continue Shopping", 'lang_webshop')."</a>";
						}

						//$out .= " <a href='".get_the_permalink($post_id_cart)."' class='wp-block-button__link'>".__("Go to your cart", 'lang_webshop')." ".apply_filters('get_css_icon', 'chevron_right')."</a>";

					$out .= "</div>";

				//$out .= "</div>";

			$out .= "</div>";
		}

		return $out;
	}

	function get_order_status_for_select($data = array())
	{
		if(!isset($data['current'])){			$data['current'] = '';}
		if(!isset($data['exclude'])){			$data['exclude'] = array();}
		if(!isset($data['choose_here_text'])){	$data['choose_here_text'] = __("Choose Here", 'lang_webshop');}

		$arr_out = array(
			'' => "-- ".$data['choose_here_text']." --",
			'unknown' => __("Unknown", 'lang_webshop'),
			'cancelled' => __("Cancelled", 'lang_webshop'),
			'failed' => __("Failed", 'lang_webshop'),
			'wrong_amount' => __("Wrong Amount", 'lang_webshop'),
			'cancel_purchase' => __("Cancel Purchase", 'lang_webshop'),
			'repaid' => __("Repaid", 'lang_webshop'),
			'quoted' => __("Quoted", 'lang_webshop'),
			'ordered' => __("Ordered", 'lang_webshop'),
			'paid' => __("Paid", 'lang_webshop'),
			'sent' => __("Sent to Customer", 'lang_webshop'),
			'finalized' => __("Finalized", 'lang_webshop'),
		);

		if(count($data['exclude']) > 0)
		{
			$current_value = '';

			if(isset($arr_out[$data['current']]))
			{
				$current_value = $arr_out[$data['current']];
			}

			$arr_out = array_diff_key($arr_out, array_flip($data['exclude']));

			if($data['current'] != '' && $current_value != '')
			{
				$arr_out[$data['current']] = $current_value;
			}
		}

		return $arr_out;
	}

	function get_order_status($data)
	{
		global $done_text, $error_text;

		if(!isset($data['is_editable'])){		$data['is_editable'] = false;}

		do_action('load_font_awesome');

		$out = "";

		$order_status_orig = $order_status = get_post_meta($data['order_id'], $this->meta_prefix.'order_status', true);

		if(IS_EDITOR)
		{
			$arr_order_status = $this->get_order_status_for_select(['current' => $order_status, 'exclude' => ['unknown', 'failed', 'wrong_amount', 'cancel_purchase']]);
		}

		else
		{
			if(in_array($order_status, ['unknown', 'cancelled']))
			{
				$data['is_editable'] = false;
			}

			$arr_order_status = $this->get_order_status_for_select(['current' => $order_status, 'exclude' => ['unknown', 'cancelled', 'failed', 'wrong_amount', 'repaid', 'quoted', 'ordered', 'paid', 'sent', 'finalized']]);
		}

		if($data['is_editable'] == true)
		{
			if(isset($_POST['btnWebshopOrderUpdate']))
			{
				$order_status = check_var('order_status');

				if($order_status != $order_status_orig)
				{
					if(wp_verify_nonce($_POST['_wpnonce_order_update'], 'order_update_'.$data['order_id']))
					{
						switch($order_status)
						{
							case 'cancelled':
							case 'repaid':
								$stock_post_name = $this->get_post_name_for_type('stock');

								if($stock_post_name != '')
								{
									$arr_products = get_post_meta($data['order_id'], $this->meta_prefix.'products', true);

									if(is_array($arr_products))
									{
										foreach($arr_products as $key => $arr_product)
										{
											$product_stock = get_post_meta($arr_product['id'], $this->meta_prefix.$stock_post_name, true);

											if($product_stock != '' && $arr_product['amount'] > 0)
											{
												update_post_meta($arr_product['id'], $this->meta_prefix.$stock_post_name, ($product_stock + $arr_product['amount']));
											}
										}
									}
								}
							break;
						}

						update_post_meta($data['order_id'], $this->meta_prefix.'order_status', $order_status);

						$done_text = __("The status was updated", 'lang_webshop');
					}

					else
					{
						$error_text = __("You were not allowed to change the status", 'lang_webshop');
					}
				}
			}

			$out .= "<form".apply_filters('get_form_attr', "").">"
				.get_notification(array('add_container' => true))
				.show_select(array('data' => $arr_order_status, 'name' => 'order_status', 'text' => __("Status", 'lang_webshop'), 'value' => $order_status))
				."<div".get_form_button_classes().">"
					.show_button(array('name' => 'btnWebshopOrderUpdate', 'text' => __("Update", 'lang_webshop')))
					.wp_nonce_field('order_update_'.$data['order_id'], '_wpnonce_order_update', true, false)
				."</div>"
			."</form>";
		}

		else
		{
			switch($order_status)
			{
				case 'unknown':
				case 'repaid':
				case 'cancelled':
				case 'failed':
				case 'wrong_amount':
					$out .= "<span class='color_red nowrap'><i class='fa fa-times red'></i> ".$arr_order_status[$order_status]."</span>";
				break;

				default:
				case 'quoted':
				case 'ordered':
					$out .= "<span class='color_yellow nowrap'><i class='fa fa-check yellow'></i> ".$arr_order_status[$order_status]."</span>";
				break;

				case 'paid':
				case 'sent':
				case 'finalized':
					$out .= "<span class='color_green nowrap'><i class='fa fa-check green'></i> ".$arr_order_status[$order_status]."</span>";
				break;
			}
		}

		return $out;
	}

	function block_render_order_confirmation_callback($attributes)
	{
		global $wpdb, $post, $error_text;

		$order_id = $post->ID;

		$out = "";

		$obj_encryption = new mf_encryption(__CLASS__);

		$order_key = str_replace(" ", "+", check_var('order_key'));

		$out .= "<div".parse_block_attributes(array('class' => "widget webshop_order_confirmation square", 'attributes' => $attributes)).">";

			$order_id_check = $obj_encryption->decrypt($order_key, md5(AUTH_KEY));

			if($order_id > 0 && $order_id == $order_id_check)
			{
				$order_status = get_post_meta($order_id, $this->meta_prefix.'order_status', true);

				if(!in_array($order_status, ['cancelled', 'repaid', 'sent', 'finalized']) && (isset($_POST['btnWebshopOrderChange']) || isset($_POST['btnWebshopOrderAddMore'])))
				{
					if(isset($_POST['btnWebshopOrderChange']))
					{
						$has_correct_nonce = wp_verify_nonce($_POST['_wpnonce_order_change'], 'order_change_'.$order_id);
					}

					else
					{
						$has_correct_nonce = wp_verify_nonce($_POST['_wpnonce_order_add_more'], 'order_add_more_'.$order_id);
					}

					if($has_correct_nonce)
					{
						$this->order_cart_hash = $this->get_cookie();

						$order_id_child = $wpdb->get_var($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

						if(!($order_id_child > 0))
						{
							$post_data = array(
								'post_type' => $this->post_type_orders,
								'post_status' => 'draft',
								//'post_title' => $this->order_cart_hash,
								'post_title' => $this->order_cart_hash,
								'meta_input' => apply_filters('filter_meta_input', array(
									$this->meta_prefix.'cart_hash' => $this->order_cart_hash,
									//$this->meta_prefix.'products' => $arr_products,
								)),
							);

							$order_id_child = wp_insert_post($post_data);
						}

						if($order_id_child > 0)
						{
							if($order_id_child != $order_id)
							{
								$post_data = array(
									'ID' => $order_id_child,
									'post_parent' => $order_id,
								);

								if(wp_update_post($post_data) > 0)
								{
									if(isset($_POST['btnWebshopOrderChange']))
									{
										$post_id_redirect = apply_filters('get_block_search', 0, 'mf/webshopcart');
									}

									else
									{
										$post_id_redirect = apply_filters('get_block_search', 0, 'mf/webshopsearch');
									}

									if($post_id_redirect > 0)
									{
										mf_redirect(get_the_permalink($post_id_redirect));
									}

									else
									{
										$error_text = __("I could not find a page to send you to", 'lang_webshop');
									}
								}

								else
								{
									$error_text = __("I could not connect the order to a parent", 'lang_webshop');

									if(IS_SUPER_ADMIN)
									{
										$error_text .= " (".var_export($post_data, true).")";
									}
								}
							}

							else
							{
								$error_text = __("This order is already in use", 'lang_webshop');
							}
						}

						else
						{
							$error_text = __("I could not find the order for you", 'lang_webshop');

							/*if(IS_SUPER_ADMIN)
							{
								$error_text .= " (".$order_id." -> ".$order_status." -> ".$wpdb->last_query.")";
							}*/
						}
					}

					else
					{
						$error_text = __("You were not allowed to change the order", 'lang_webshop');
					}
				}

				do_action('load_grid_columns');

				$plugin_include_url = plugin_dir_url(__FILE__);
				mf_enqueue_style('style_webshop_order_confirmation', $plugin_include_url."style_order_confirmation.css");

				$order_post_status = get_post_field('post_status', $order_id);
				$order_parent = get_post_field('post_parent', $order_id);
				$order_date = get_post_field('post_date', $order_id);

				$order_number = get_post_meta($order_id, $this->meta_prefix.'cart_hash', true);
				$arr_products = get_post_meta($order_id, $this->meta_prefix.'products', true);

				$this->order_details = [];

				foreach($this->arr_meta_keys as $meta_key)
				{
					$this->order_details[$meta_key] = get_post_meta($order_id, $this->meta_prefix.$meta_key, true);

					if($this->order_details[$meta_key] != '')
					{
						$this->order_details[$meta_key] = $obj_encryption->decrypt($this->order_details[$meta_key], md5($order_number));
					}
				}

				$out .= "<h1>";

					if($order_post_status == 'publish')
					{
						$out .= ($this->order_details['first_name'] != '' ? sprintf(__("Thanks for your order, %s!", 'lang_webshop'), $this->order_details['first_name']) : __("Thanks for your order!", 'lang_webshop'));
					}

					else
					{
						$out .= __("Ongoing order...", 'lang_webshop');
					}

				$out .= "</h1>"
				.get_notification()
				."<ul class='grid_columns'>"; // @ ".format_date($order_date)."

					if($this->order_details['first_name'] != '' || $this->order_details['last_name'] != '' || $this->order_details['address_street'] != '' || $this->order_details['address_zip'] != '' || $this->order_details['address_city'] != '')
					{
						$out .= "<li>
							<div class='grid_content'>
								<span class='grid_title'>".__("Billing", 'lang_webshop')."</span>
								<p class='grid_text'>";

									if($this->order_details['first_name'] != '' || $this->order_details['last_name'] != '')
									{
										$out .= $this->order_details['first_name']." ".$this->order_details['last_name']."<br>";
									}

									if($this->order_details['address_street'] != '' || $this->order_details['address_zip'] != '' || $this->order_details['address_city'] != '')
									{
										$out .= $this->order_details['address_street']."<br>"
										.$this->order_details['address_zip']." ".$this->order_details['address_city'];
									}

								$out .= "</p>";

							$out .= "</div>
						</li>";
					}

					if($this->order_details['contact_phone'] != '' || $this->order_details['contact_email'] != '')
					{
						$out .= "<li>
							<div class='grid_content'>
								<span class='grid_title'>".__("Contact", 'lang_webshop')."</span>
								<p class='grid_text'>";

									if($this->order_details['contact_phone'] != '')
									{
										$out .= "<a href='".format_phone_no($this->order_details['contact_phone'])."'>".$this->order_details['contact_phone']."</a><br>";
									}

									if($this->order_details['contact_email'] != '')
									{
										$out .= "<a href='mailto:".$this->order_details['contact_email']."'>".$this->order_details['contact_email']."</a><br>";
									}

								$out .= "</p>";

							$out .= "</div>
						</li>";
					}

					$out .= "<li>
						<div class='grid_content'>
							<span class='grid_title'>".__("Order", 'lang_webshop')."</span>
							<p class='grid_text'>"
								//."#".$order_number."<br>"
								."#".$order_id."<br>"
								.$order_date."<br>"
								.$this->get_order_status(array('order_id' => $order_id, 'is_editable' => (IS_EDITOR ? true : (get_option('setting_webshop_order_user_change_status', 'yes') == 'yes'))))."<br>"
							."</p>
						</div>
					</li>";

					// More Information
					########################
					if($order_parent > 0)
					{
						$arr_products = get_post_meta_or_default($order_parent, $this->meta_prefix.'products', true, []);
					}

					else
					{
						$arr_products = get_post_meta_or_default($order_id, $this->meta_prefix.'products', true, []);
					}

					foreach($arr_products as $key => $arr_product)
					{
						$arr_product_checkout_information = get_post_meta($arr_product['id'], $this->meta_prefix.'product_checkout_information', false);

						if(is_array($arr_product_checkout_information) && count($arr_product_checkout_information) > 0)
						{
							$product_id_temp = $product_amount_temp = "";

							$arr_checkout_information = $this->get_checkout_information();

							for($i = 0; $i < $arr_product['amount']; $i++)
							{
								if($arr_product['id'] != $product_id_temp || $i != $product_amount_temp)
								{
									if($product_id_temp != '' || $product_amount_temp != '')
									{
											$out .= "</p>
											</div>
										</li>";
									}

									$out .= "<li>
										<div class='grid_content'>
											<span class='grid_title'>".get_the_title($arr_product['id'])." #".($i + 1)."</span>
											<p class='grid_text'>";
								}

								foreach($arr_product_checkout_information as $checkout_name)
								{
									$meta_key = $checkout_name.'_'.$arr_product['id'].'_'.$i;

									$order_detail = get_post_meta($order_id, $this->meta_prefix.'checkout_name_'.$meta_key, true);

									$out .= "<strong>".$arr_checkout_information[$checkout_name]['name'].":</strong> ";

										if(in_array($arr_checkout_information[$checkout_name]['type'], ['checkbox_multiple', 'select_multiple']))
										{
											$j = 0;

											if(is_array($order_detail))
											{
												foreach($order_detail as $key => $value)
												{
													$out .= ($j > 0 ? ", " : "").$arr_checkout_information[$checkout_name]['data'][$value];

													$j++;
												}
											}
										}

										else
										{
											$out .= (is_array($order_detail) ? var_export($order_detail, true) : $order_detail);
										}

									$out .= "<br>";
								}

								$product_id_temp = $arr_product['id'];
								$product_amount_temp = $i;
							}

							if($product_id_temp != '' || $product_amount_temp != '')
							{
									$out .= "</p>
									</div>
								</li>";
							}
						}
					}
					########################

				$out .= "</ul>";

				if(!in_array($order_status, ['cancelled', 'repaid', 'sent', 'finalized']))
				{
					$out .= "<form".apply_filters('get_form_attr', "").">"
						."<div".get_form_button_classes().">"
							.show_button(array('name' => 'btnWebshopOrderChange', 'text' => __("Change Information", 'lang_webshop')))
							.wp_nonce_field('order_change_'.$order_id, '_wpnonce_order_change', true, false)
						."</div>"
					."</form>";
				}

				if(is_array($arr_products) && count($arr_products) > 0)
				{
					$setting_webshop_tax_display = get_option('setting_webshop_tax_display');
					$setting_webshop_shipping_cost = get_option_or_default('setting_webshop_shipping_cost', 0);

					$out .= "<h2>".__("Products", 'lang_webshop')."</h2>
					<table".apply_filters('get_table_attr', "").">";

						$arr_header[] = __("Product", 'lang_webshop');
						$arr_header[] = __("Amount", 'lang_webshop');
						$arr_header[] = __("Price", 'lang_webshop');

						if($setting_webshop_tax_display == 'yes')
						{
							$arr_header[] = __("Tax", 'lang_webshop');
							$arr_header[] = __("Subtotal", 'lang_webshop');
						}

						$out .= show_table_header($arr_header)
						."<tbody>";

							foreach($arr_products as $key => $arr_product)
							{
								$product_variations_text = $this->get_variations_text($arr_product);

								$out .= "<tr>
									<td>
										<a href='".get_the_permalink($arr_product['id'])."'>".get_the_title($arr_product['id'])."</a>";

										if($product_variations_text != '')
										{
											$out .= "<small>".$product_variations_text."</small>";
										}

									$out .= "</td>
									<td>".$arr_product['amount']."</td>
									<td>".$this->display_price(array('price' => $arr_product['price']))."</td>";

									if($setting_webshop_tax_display == 'yes')
									{
										$out .= "<td>".$this->get_tax(array('price' => $arr_product['price'], 'suffix' => true))."</td>
										<td>".$this->display_price(array('price' => $arr_product['price'] * $arr_product['amount']))."</td>";
									}

								$out .= "</tr>";
							}

						$out .= "</tbody>
					</table>";

					if($order_post_status == 'publish')
					{
						if(!in_array($order_status, ['cancelled', 'repaid', 'sent', 'finalized']))
						{
							$out .= "<form".apply_filters('get_form_attr', "").">"
								."<div".get_form_button_classes().">"
									.show_button(array('name' => 'btnWebshopOrderAddMore', 'text' => __("Add more to this order", 'lang_webshop')))
									.wp_nonce_field('order_add_more_'.$order_id, '_wpnonce_order_add_more', true, false)
								."</div>"
							."</form>";
						}

						$payment_method = get_post_meta($order_id, $this->meta_prefix.'payment_method', true);
						$payment_method_id = get_post_meta($order_id, $this->meta_prefix.'payment_method_id', true);
						$test_mode = get_post_meta($order_id, $this->meta_prefix.'test_mode', true);
						$shipping_cost = get_post_meta($order_id, $this->meta_prefix.'shipping_cost', true);
						$invoice_cost = get_post_meta($order_id, $this->meta_prefix.'invoice_cost', true);
						$total_sum_invoice = get_post_meta($order_id, $this->meta_prefix.'total_sum_invoice', true);
						$total_sum = get_post_meta($order_id, $this->meta_prefix.'total_sum', true);
						$total_tax = get_post_meta($order_id, $this->meta_prefix.'total_tax', true);
						$paid_currency = get_post_meta($order_id, $this->meta_prefix.'paid_currency', true);
						$paid_tax_display = get_post_meta_or_default($order_id, $this->meta_prefix.'paid_tax_display', true, get_option('setting_webshop_tax_display', 'yes'));

						$paid_tax_display_prefix = ($paid_tax_display == 'yes' ? __("excl. tax", 'lang_webshop') : __("incl. tax", 'lang_webshop'));

						$payment_method_name = $this->get_payment_method_name($payment_method);

						$out .= "<h2>".__("Summary", 'lang_webshop')."</h2>
						<table".apply_filters('get_table_attr', "").">
							<tbody>
								<tr>
									<td>".__("Payment Method", 'lang_webshop')."</td>
									<td>"
										.$payment_method_name;

										switch($payment_method)
										{
											case 'swish_manual':
												if($order_status == 'ordered')
												{
													$setting_webshop_swish_company_number = get_option('setting_webshop_swish_company_number');
													$setting_webshop_swish_company_prefix = get_option('setting_webshop_swish_company_prefix');

													$swish_link = "https://app.swish.nu/1/p/sw/?sw=".$setting_webshop_swish_company_number."&amt=".$total_sum."&cur=".$paid_currency."&msg=".($setting_webshop_swish_company_prefix != '' ? $setting_webshop_swish_company_prefix." " : "").$order_id."-".$order_number."&src=qr";

													$out .= get_toggler_container(array('type' => 'start', 'id' => 'swish_manual', 'text' => __("Not sure that you have paid?", 'lang_webshop')));

														$out .= "<div class='swish_manual_form'>";

															$step_number = 1;

															if(is_plugin_active("mf_qr_code/index.php"))
															{
																mf_enqueue_script('script_webshop_order_confirmation_swish_manual', $plugin_include_url."script_order_confirmation_swish_manual.js", array(
																	'ajax_url' => admin_url('admin-ajax.php'),
																	'swish_link' => $swish_link,
																));

																$out .= "<p class='strong'>".sprintf(__("%d. Open the Swish app and scan the QR code", 'lang_webshop'), $step_number)."</p>
																<div class='swish_manual_qr_code'>".apply_filters('get_loading_animation', '')."</div>";

																$step_number++;
															}

															$out .= "<p class='strong'>".sprintf(__("%d. I am already on my phone", 'lang_webshop'), $step_number)."</p>"
															."<p>".sprintf(__("Click to open the %sSwish app%s.", 'lang_webshop'), "<a href='".$swish_link."' rel='".$swish_link."' class='strong'>", "</a>")."</p>";

														$out .= "</div>";

													$out .= get_toggler_container(array('type' => 'end'));
												}
											break;
										}

									$out .= "</td>
								</tr>";

								if(IS_SUPER_ADMIN && $test_mode != 'no')
								{
									do_action('load_font_awesome');

									$out .= "<tr>
										<td>".__("Test Mode", 'lang_webshop')."</td>
										<td><i class='fa fa-exclamation-triangle yellow'></i></td>
									</tr>";
								}

								if($setting_webshop_shipping_cost > 0 || $shipping_cost > 0)
								{
									$out .= "<tr>
										<td>".__("Shipping Cost", 'lang_webshop')."</td>
										<td>".$shipping_cost." ".$paid_currency." ".$paid_tax_display_prefix."</td>
									</tr>";
								}

								if($payment_method == 'invoice')
								{
									if($invoice_cost != '')
									{
										$out .= "<tr>
											<td>".__("Invoice Total", 'lang_webshop')."</td>
											<td>".$invoice_cost." ".$paid_currency." ".$paid_tax_display_prefix."</td>
										</tr>";
									}

									if($total_sum_invoice != '' && $total_sum_invoice != $total_sum)
									{
										$out .= "<tr>
											<td>".__("Invoice Total", 'lang_webshop')."</td>
											<td>".($total_sum_invoice - $total_sum)." ".$paid_currency." ".$paid_tax_display_prefix."</td>
										</tr>";
									}
								}

								if($total_sum != '')
								{
									$out .= "<tr>
										<td>".__("Total", 'lang_webshop')."</td>
										<td>".$total_sum." ".$paid_currency." ".$paid_tax_display_prefix."</td>
									</tr>";
								}

								if($setting_webshop_tax_display == 'yes' && $total_tax != '')
								{
									$out .= "<tr>
										<td>".__("Tax", 'lang_webshop')."</td>
										<td>".$total_tax." ".$paid_currency."</td>
									</tr>";
								}

							$out .= "</tbody>
						</table>";
					}
				}
			}

			else
			{
				$out .= "<h1>".__("Order Confirmation", 'lang_webshop')."</h1>
				<p>".__("I am sorry, but I could not find the order for you. Please try again, and contact an admin if the problem persists.", 'lang_webshop')."</p>";

				if(IS_SUPER_ADMIN)
				{
					$out .= "<p>".$order_id." == ".$order_id_check." (".$order_key.")</p>";
				}
			}

			$post_id_search = apply_filters('get_block_search', 0, 'mf/webshopsearch');

			if($post_id_search > 0)
			{
				$out .= "<div class='wp-block-button'>
					<a href='".get_the_permalink($post_id_search)."' class='wp-block-button__link'>".__("Go to the Shop", 'lang_webshop')."</a>
				</div>";
			}

		$out .= "</div>";

		return $out;
	}

	function enqueue_block_editor_assets()
	{
		$plugin_include_url = plugin_dir_url(__FILE__);
		$plugin_version = get_plugin_version(__FILE__);

		wp_register_script('script_webshop_block_wp', $plugin_include_url."block/script_wp.js", array('wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'wp-block-editor'), $plugin_version, true);

		wp_localize_script('script_webshop_block_wp', 'script_webshop_block_wp', array(
			'block_title_timeline' => __("Webshop", 'lang_webshop')." - ".__("Timeline", 'lang_webshop'),
			'block_description_timeline' => __("Display Timeline", 'lang_webshop'),
			'block_title_search' => __("Webshop", 'lang_webshop')." - ".__("Search", 'lang_webshop'),
			'block_description_search' => __("Display Search", 'lang_webshop'),
			'yes_no_for_select' => get_yes_no_for_select(),
			'webshop_search_label' => __("Display Search Box", 'lang_webshop'),
			'webshop_filter_label' => __("Display Filters", 'lang_webshop'),
			'webshop_default_category_label' => __("Default Category", 'lang_webshop'),
			'arr_webshop_category' => $this->get_categories_for_select(), //array('include_on' => 'products')
			'block_title4' => __("Webshop", 'lang_webshop')." - ".__("Cart", 'lang_webshop'),
			'block_description4' => __("Display Cart", 'lang_webshop'),
			'block_title6' => __("Webshop", 'lang_webshop')." - ".__("More Images", 'lang_webshop'),
			'block_description6' => __("Display More Images", 'lang_webshop'),
			'block_title5' => __("Webshop", 'lang_webshop')." - ".__("Buy Button", 'lang_webshop'),
			'block_description5' => __("Display Buy Button", 'lang_webshop'),
			'block_title_confirmation' => __("Webshop", 'lang_webshop')." - ".__("Order Confirmation", 'lang_webshop'),
			'block_description_confirmation' => __("Display Order Confirmation", 'lang_webshop'),
		));
	}

	function init()
	{
		load_plugin_textdomain('lang_webshop', false, str_replace("/include", "", dirname(plugin_basename(__FILE__)))."/lang/");

		// Post types
		#######################
		register_post_type($this->post_type_categories, $args = array(
			'labels' => array(
				'name' => __("Categories", 'lang_webshop'),
				'singular_name' => __("Category", 'lang_webshop'),
				'menu_name' => __("Categories", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => false,
			'show_ui' => true,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'supports' => array('title', 'page-attributes', 'revisions'),
			'hierarchical' => true,
			'has_archive' => false,
		));

		register_post_type($this->post_type_products, array(
			'labels' => array(
				'name' => __("Products", 'lang_webshop'),
				'singular_name' => __("Product", 'lang_webshop'),
				'menu_name' => __("Products", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => true,
			'show_in_menu' => false,
			'show_in_rest' => true,
			'supports' => array('title', 'editor', 'page-attributes', 'thumbnail', 'excerpt', 'revisions'),
			'hierarchical' => true,
			'has_archive' => false,
			'rewrite' => array('slug' => 'product'),
		));

		register_post_type($this->post_type_variations, $args = array(
			'labels' => array(
				'name' => __("Variations", 'lang_webshop'),
				'singular_name' => __("Variation", 'lang_webshop'),
				'menu_name' => __("Variations", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => false,
			'show_ui' => true,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'supports' => array('title', 'page-attributes', 'revisions'),
			'hierarchical' => true,
			'has_archive' => false,
		));

		register_post_type($this->post_type_custom_categories, array(
			'labels' => array(
				'name' => __("Custom Categories", 'lang_webshop'),
				'singular_name' => __("Custom Category", 'lang_webshop'),
				'menu_name' => __("Custom Categories", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => false,
			'show_ui' => true,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'supports' => array('title', 'page-attributes', 'revisions'),
			'hierarchical' => true,
			'has_archive' => false,
		));

		register_post_type($this->post_type_document_type, array(
			'labels' => array(
				'name' => __("Filters", 'lang_webshop'),
				'singular_name' => __("Filter", 'lang_webshop'),
				'menu_name' => __("Filters", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => false,
			'show_ui' => true,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'supports' => array('title', 'page-attributes'),
			'hierarchical' => true,
			'has_archive' => false,
		));

		register_post_type($this->post_type_location, array(
			'labels' => array(
				'name' => __("Locations", 'lang_webshop'),
				'singular_name' => __("Location", 'lang_webshop'),
				'menu_name' => __("Locations", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => false,
			'show_ui' => true,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'supports' => array('title', 'page-attributes'),
			'hierarchical' => true,
			'has_archive' => false,
		));

		register_post_type($this->post_type_customers, array(
			'labels' => array(
				'name' => __("Customers", 'lang_webshop'),
				'singular_name' => __("Customer", 'lang_webshop'),
				'menu_name' => __("Customers", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => false,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'supports' => array('title', 'revisions'),
			'hierarchical' => true,
			'has_archive' => false,
		));

		register_post_type($this->post_type_delivery_type, array(
			'labels' => array(
				'name' => __("Delivery Types", 'lang_webshop'),
				'singular_name' => __("Delivery Type", 'lang_webshop'),
				'menu_name' => __("Delivery Types", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => false,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'supports' => array('title'),
			'hierarchical' => true,
			'has_archive' => false,
		));

		register_post_type($this->post_type_orders, array(
			'labels' => array(
				'name' => __("Orders", 'lang_webshop'),
				'singular_name' => __("Order", 'lang_webshop'),
				'menu_name' => __("Orders", 'lang_webshop'),
				'all_items' => __("List", 'lang_webshop'),
				'edit_item' => __("Edit", 'lang_webshop'),
				'view_item' => __("View", 'lang_webshop'),
				'add_new_item' => __("Add New", 'lang_webshop'),
			),
			'public' => true,
			'show_in_menu' => false,
			'show_in_nav_menus' => false,
			'show_in_rest' => true,
			'exclude_from_search' => true,
			'supports' => array('title', 'editor', 'page-attributes', 'revisions'),
			'hierarchical' => true,
			'has_archive' => false,
			'rewrite' => array('slug' => 'order'),
		));

		flush_rewrite_rules();
		#######################

		register_block_type('mf/webshoptimeline', array(
			'editor_script' => 'script_webshop_block_wp',
			'editor_style' => 'style_base_block_wp',
			'render_callback' => array($this, 'block_render_timeline_callback'),
		));

		register_block_type('mf/webshopsearch', array(
			'editor_script' => 'script_webshop_block_wp',
			'editor_style' => 'style_base_block_wp',
			'render_callback' => array($this, 'block_render_search_callback'),
		));

		register_block_type('mf/webshopcart', array(
			'editor_script' => 'script_webshop_block_wp',
			'editor_style' => 'style_base_block_wp',
			'render_callback' => array($this, 'block_render_cart_callback'),
		));

		register_block_type('mf/webshopmoreimages', array(
			'editor_script' => 'script_webshop_block_wp',
			'editor_style' => 'style_base_block_wp',
			'render_callback' => array($this, 'block_render_more_images_callback'),
		));

		register_block_type('mf/webshopbuybutton', array(
			'editor_script' => 'script_webshop_block_wp',
			'editor_style' => 'style_base_block_wp',
			'render_callback' => array($this, 'block_render_buy_button_callback'),
		));

		register_block_type('mf/webshopconfirmation', array(
			'editor_script' => 'script_webshop_block_wp',
			'editor_style' => 'style_base_block_wp',
			'render_callback' => array($this, 'block_render_order_confirmation_callback'),
		));
	}

	function admin_notices()
	{
		global $wpdb, $done_text, $notice_text, $error_text;

		if(IS_ADMINISTRATOR && wp_is_block_theme() == true)
		{
			if($done_text == '' && $notice_text == '' && $error_text == '')
			{
				$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_name = %s LIMIT 0, 1", 'wp_template', 'single-'.$this->post_type_products));

				if($wpdb->num_rows == 0)
				{
					$notice_text = sprintf(__("You need to %screate a single template%s for Products", 'lang_webshop'), "<a href='".admin_url("site-editor.php?p=/template")."'>", "</a>");
				}
			}

			if($done_text == '' && $notice_text == '' && $error_text == '')
			{
				$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_name = %s LIMIT 0, 1", 'wp_template', 'single-'.$this->post_type_orders));

				if($wpdb->num_rows == 0)
				{
					$notice_text = sprintf(__("You need to %screate a single template%s for Orders", 'lang_webshop'), "<a href='".admin_url("site-editor.php?p=/template")."'>", "</a>");
				}
			}

			if($done_text == '' && $notice_text == '' && $error_text == '')
			{
				$setting_webshop_shipping_free_limit = get_option_or_default('setting_webshop_shipping_free_limit', 0);
				$setting_webshop_shipping_cost = get_option_or_default('setting_webshop_shipping_cost', 0);

				$product_type_post_name = $this->get_post_name_for_type('product_type');

				if(($setting_webshop_shipping_free_limit > 0 || $setting_webshop_shipping_cost > 0) && $product_type_post_name == '')
				{
					$notice_text = sprintf(__("You have set %sshipping cost in the settings%s, but there are no %sproducts%s that are physical.", 'lang_webshop'), "<a href='".admin_url("options-general.php?page=settings_mf_base#settings_webshop_shipping")."'>", "</a>", "<a href='".admin_url("edit.php?post_type=".$this->post_type_products)."'>", "</a>");
				}
			}

			echo get_notification();
		}
	}

	function settings_webshop()
	{
		$options_area_orig = __FUNCTION__;

		// Webshop
		############################
		$options_area = $options_area_orig;

		add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

		$arr_settings = array(
			'setting_webshop_currency' => __("Currency", 'lang_webshop'),
			'setting_webshop_tax_rate' => __("VAT", 'lang_webshop'),
			'setting_webshop_tax_enter' => __("Enter Price", 'lang_webshop'),
			'setting_webshop_tax_display' => __("Display Price", 'lang_webshop'),
		);

		show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings));
		############################

		//Search
		############################
		$options_area = $options_area_orig."_search";

		add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

		$arr_settings = array(
			'setting_webshop_display_sort' => __("Display Sort", 'lang_webshop'),
			'setting_webshop_sort_default' => __("Sort Default", 'lang_webshop'),
		);

		if($this->get_post_name_for_type('interval') != '')
		{
			$arr_settings['setting_range_min_default'] = __("Default range minimum", 'lang_webshop');
			$arr_settings['setting_range_choices'] = __("Custom range choices", 'lang_webshop');
		}

		show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings));
		############################

		// Shipping
		############################
		$options_area = $options_area_orig."_shipping";

		add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

		$arr_settings = array(
			'setting_webshop_shipping_cost' => __("Shipping Cost", 'lang_webshop'),
			'setting_webshop_shipping_free_limit' => __("Limit for Free Shipping", 'lang_webshop'),
		);

		show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings));
		############################

		// Payment
		############################
		$options_area = $options_area_orig."_payment";

		add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

		$arr_settings = $arr_settings_stripe = $arr_settings_swish = [];

		$arr_settings['setting_webshop_payment_alternatives'] = __("Payment Alternatives", 'lang_webshop');

		$setting_webshop_payment_alternatives = get_option_or_default('setting_webshop_payment_alternatives', []);

		if(count($setting_webshop_payment_alternatives) > 1)
		{
			$arr_settings['setting_webshop_prefered_payment_alternative'] = " - ".__("Prefered", 'lang_webshop');
		}

		$arr_settings['setting_webshop_product_time_limit'] = __("Time Limit on Stock Products", 'lang_webshop');

		if(in_array('stripe_test', $setting_webshop_payment_alternatives) || get_option('setting_webshop_stripe_public_key_test') != '' || get_option('setting_webshop_stripe_secret_key_test') != '')
		{
			$arr_settings_stripe['setting_webshop_stripe_public_key_test'] = __("Stripe", 'lang_webshop')." (".__("Public Key", 'lang_webshop')." - ".__("Test", 'lang_webshop').")";
			$arr_settings_stripe['setting_webshop_stripe_secret_key_test'] = __("Stripe", 'lang_webshop')." (".__("Secret Key", 'lang_webshop')." - ".__("Test", 'lang_webshop').")";
		}

		if(in_array('stripe', $setting_webshop_payment_alternatives) || get_option('setting_webshop_stripe_public_key') != '' || get_option('setting_webshop_stripe_secret_key') != '')
		{
			$arr_settings_stripe['setting_webshop_stripe_public_key'] = __("Stripe", 'lang_webshop')." (".__("Public Key", 'lang_webshop').")";
			$arr_settings_stripe['setting_webshop_stripe_secret_key'] = __("Stripe", 'lang_webshop')." (".__("Secret Key", 'lang_webshop').")";
		}

		if(get_option('setting_webshop_stripe_public_key_test') == '' && get_option('setting_webshop_stripe_secret_key_test') == '' && get_option('setting_webshop_stripe_public_key') == '' && get_option('setting_webshop_stripe_secret_key') == '')
		{
			$arr_settings = array_merge($arr_settings, $arr_settings_stripe);
			$arr_settings_stripe = [];
		}

		else
		{
			$arr_settings_stripe['setting_webshop_stripe_fee_percent'] = __("Fee", 'lang_webshop');
			$arr_settings_stripe['setting_webshop_stripe_fee_currency'] = __("Fee", 'lang_webshop');
		}

		if(in_array('swish_manual', $setting_webshop_payment_alternatives) || get_option('setting_webshop_swish_company_number') != '' || get_option('setting_webshop_swish_company_prefix') != '')
		{
			$arr_settings_swish['setting_webshop_swish_company_number'] = __("Swish", 'lang_webshop')." (".__("Company Number", 'lang_webshop').")";
			$arr_settings_swish['setting_webshop_swish_company_prefix'] = " - ".__("Payment Prefix", 'lang_webshop');
		}

		if(in_array('swish', $setting_webshop_payment_alternatives) || get_option('setting_webshop_swish_merchant_number') != '')
		{
			$arr_settings_swish['setting_webshop_swish_merchant_number'] = __("Swish", 'lang_webshop')." (".__("Merchant Number", 'lang_webshop').")";

			if(get_option('setting_webshop_swish_merchant_number') != '' || get_option('setting_webshop_swish_certificate_root_file') != '' || get_option('setting_webshop_swish_certificate_file') != '' || get_option('setting_webshop_swish_key_file') != '')
			{
				$arr_settings_swish['setting_webshop_swish_certificate_root_file'] = " - ".__("Certificate Root File", 'lang_webshop');
				$arr_settings_swish['setting_webshop_swish_certificate_file'] = " - ".__("Certificate File", 'lang_webshop');
				$arr_settings_swish['setting_webshop_swish_key_file'] = " - ".__("Key File", 'lang_webshop');
			}
		}

		if(get_option('setting_webshop_swish_company_number') == '' && get_option('setting_webshop_swish_company_prefix') == '' && get_option('setting_webshop_swish_merchant_number') == '' && get_option('setting_webshop_swish_certificate_root_file') == '' && get_option('setting_webshop_swish_certificate_file') == '' && get_option('setting_webshop_swish_key_file') == '')
		{
			$arr_settings = array_merge($arr_settings, $arr_settings_swish);
			$arr_settings_swish = [];
		}

		if(in_array('invoice', $setting_webshop_payment_alternatives) || get_option('setting_webshop_invoice_cost') != '')
		{
			$arr_settings['setting_webshop_invoice_cost'] = __("Invoice Cost", 'lang_webshop');
		}

		if(in_array('bank_transfer', $setting_webshop_payment_alternatives) || get_option('setting_webshop_bank_transfer_number') != '')
		{
			$arr_settings['setting_webshop_bank_transfer_number'] = __("Bank Transfer Number", 'lang_webshop');
		}

		show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings));
		############################

		// Order Stripe
		############################
		if(count($arr_settings_stripe) > 0)
		{
			$options_area = $options_area_orig."_order_stripe";

			add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

			show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings_stripe));
		}
		############################

		// Order Swish
		############################
		if(count($arr_settings_swish) > 0)
		{
			$options_area = $options_area_orig."_order_swish";

			add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

			show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings_swish));
		}
		############################

		// Order Confirmation
		############################
		$options_area = $options_area_orig."_order_confirmation";

		add_settings_section($options_area, "", array($this, $options_area."_callback"), BASE_OPTIONS_PAGE);

		$arr_settings = array(
			'setting_webshop_order_confirmation_buyer' => __("Send to Buyer", 'lang_webshop'),
		);

		if(get_option('setting_webshop_order_confirmation_buyer') == 'yes' && is_plugin_active("mf_sms/index.php"))
		{
			$arr_settings['setting_webshop_order_confirmation_buyer_sms'] = " - ".__("Send SMS as backup", 'lang_webshop');
		}

		$arr_settings['setting_webshop_order_confirmation_admin'] = __("Send to Admin", 'lang_webshop');

		if(get_option('setting_webshop_order_confirmation_admin') == 'yes')
		{
			$arr_settings['setting_webshop_order_confirmation_email'] = " - ".__("E-mail", 'lang_webshop');
		}

		$arr_settings['setting_webshop_order_user_change_status'] = __("Allow User Status Change", 'lang_webshop');

		show_settings_fields(array('area' => $options_area, 'object' => $this, 'settings' => $arr_settings));
		############################
	}

	function pre_update_option($new_value, $option_key, $old_value)
	{
		if($new_value != '')
		{
			switch($option_key)
			{
				case 'setting_webshop_stripe_secret_key_test':
				case 'setting_webshop_stripe_secret_key':
					$obj_encryption = new mf_encryption(__CLASS__);
					$new_value = $obj_encryption->encrypt($new_value, md5(AUTH_KEY));
				break;
			}
		}

		return $new_value;
	}

	function settings_webshop_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Webshop", 'lang_webshop'));
	}

		function get_currency_for_select()
		{
			return array(
				'' => "-- ".__("Choose Here", 'lang_webshop')." --",
				//'DKK' => __("Danish Krone", 'lang_webshop')." (DKK)",
				'EUR' => __("Euro", 'lang_webshop')." (EUR)",
				'USD' => __("US Dollar", 'lang_webshop')." (USD)",
				//'GBP' => __("English Pound", 'lang_webshop')." (GBP)",
				'SEK' => __("Swedish Krona", 'lang_webshop')." (SEK)",
				//'AUD' => __("Australian Dollar", 'lang_webshop')." (AUD)",
				//'CAD' => __("Canadian Dollar", 'lang_webshop')." (CAD)",
				//'ISK' => __("Icelandic Krona", 'lang_webshop')." (ISK)",
				//'JPY' => __("Japanese Yen", 'lang_webshop')." (JPY)",
				//'NZD' => __("New Zealand Dollar", 'lang_webshop')." (NZD)",
				//'NOK' => __("Norwegian Krone", 'lang_webshop')." (NOK)",
				//'CHF' => __("Swiss Franc", 'lang_webshop')." (CHF)",
				//'TRY' => __("Turkish Lira", 'lang_webshop')." (TRY)",
			);
		}

		function setting_webshop_currency_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 'SEK');

			echo show_select(array('data' => $this->get_currency_for_select(), 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_tax_rate_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 25);

			echo show_textfield(array('name' => $setting_key, 'value' => $option, 'suffix' => "%"));
		}

		function setting_webshop_tax_enter_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 'yes');

			echo show_select(array('data' => array('yes' => __("Incl. Tax", 'lang_webshop'), 'no' => __("Excl. Tax", 'lang_webshop')), 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_tax_display_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 'yes');

			echo show_select(array('data' => array('yes' => __("Excl. Tax", 'lang_webshop'), 'no' => __("Incl. Tax", 'lang_webshop')), 'name' => $setting_key, 'value' => $option));
		}

	function settings_webshop_search_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Webshop", 'lang_webshop')." - ".__("Search", 'lang_webshop'));
	}

		function setting_webshop_display_sort_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			if($option == 'yes')
			{
				$option = array('latest', 'random', 'alphabetical', 'menu_order', 'size');
			}

			echo show_select(array('data' => $this->get_sort_for_select(), 'name' => $setting_key."[]", 'value' => $option));
		}

		function setting_webshop_sort_default_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option_or_default($setting_key, 'size');

			echo show_select(array('data' => $this->get_sort_for_select(get_option('setting_webshop_display_sort')), 'name' => $setting_key, 'value' => $option, 'allow_hidden_field' => false));
		}

	function settings_webshop_shipping_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Webshop", 'lang_webshop')." - ".__("Shipping", 'lang_webshop'));
	}

		function setting_webshop_shipping_cost_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'number', 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_shipping_free_limit_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'number', 'name' => $setting_key, 'value' => $option));
		}

	function settings_webshop_payment_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Webshop", 'lang_webshop')." - ".__("Payment", 'lang_webshop'));
	}

		function setting_webshop_invoice_cost_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'number', 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_bank_transfer_number_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'text', 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_payment_alternatives_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, array('invoice'));

			echo show_select(array('data' => $this->get_payment_alternatives_for_select('admin'), 'name' => $setting_key."[]", 'value' => $option));
		}

		function setting_webshop_prefered_payment_alternative_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_select(array('data' => $this->get_prefered_payment_alternative_for_select(), 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_product_time_limit_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option_or_default($setting_key, 20);

			echo show_textfield(array('type' => 'number', 'name' => $setting_key, 'value' => $option, 'suffix' => __("minutes", 'lang_webshop')));
		}

	function settings_webshop_order_stripe_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Webshop", 'lang_webshop')." - ".__("Stripe", 'lang_webshop'));
	}

		function setting_webshop_stripe_public_key_test_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_password_field(array('name' => $setting_key, 'value' => $option, 'xtra' => " autocomplete='new-password'"));
		}

		function setting_webshop_stripe_secret_key_test_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			$obj_encryption = new mf_encryption(__CLASS__);
			$option = $obj_encryption->decrypt($option, md5(AUTH_KEY));

			echo show_password_field(array('name' => $setting_key, 'value' => $option, 'xtra' => " autocomplete='new-password'"));
		}

		function setting_webshop_stripe_public_key_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_password_field(array('name' => $setting_key, 'value' => $option, 'xtra' => " autocomplete='new-password'"));

			if($option == '')
			{
				echo "<h3>".__("Step 1: Create a Stripe Account", 'lang_webshop')."</h3>
				<ol>
					<li>".sprintf(__("Go to %sStripe's website%s.", 'lang_webshop'), "<a href='//dashboard.stripe.com/register'>", "</a>")."</li>
					<li>".__("Fill in your name, email address, and create a password.", 'lang_webshop')."</li>
					<li>".__("Confirm your email address by clicking on the link sent to your inbox.", 'lang_webshop')."</li>
				</ol>
				<h3>".__("Step 2: Log In to Your Stripe Account", 'lang_webshop')."</h3>
				<ol>
					<li>".__("After confirming your email, log in to your account with your new credentials.", 'lang_webshop')."</li>
				</ol>
				<h3>".__("Step 3: Retrieve API Keys", 'lang_webshop')."</h3>
				<ol>
					<li>".__("Navigate to 'Developers' in the sidebar or bottom left corner, and then click on 'API keys'.", 'lang_webshop')."</li>
					<li>".__("Click on the button 'Create a secret key'.", 'lang_webshop')."</li>
					<li>".__("Click on the alternative 'Build your own integration' and then the button 'Continue'.", 'lang_webshop')."</li>
					<li>".__("Click on the alternative 'Start with a template' and then the button 'Continue'.", 'lang_webshop')."</li>
					<li>".__("Check the alternative 'One-time payments' and then the button 'Continue'.", 'lang_webshop')."</li>
					<li>".__("Give the key a 'Name' and then the button 'Create key'.", 'lang_webshop')."</li>
					<li>".__("You will see both the Publishable key and the Secret key on the page now.", 'lang_webshop')."</li>
					<li>".__("If you need the Publishable key and the Secret key for test mode, click on your company name in the top right corner and then 'Switch to sandbox'.", 'lang_webshop')."</li>
				</ol>";
			}
		}

		function setting_webshop_stripe_secret_key_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			$obj_encryption = new mf_encryption(__CLASS__);
			$option = $obj_encryption->decrypt($option, md5(AUTH_KEY));

			echo show_password_field(array('name' => $setting_key, 'value' => $option, 'xtra' => " autocomplete='new-password'"));
		}

		function setting_webshop_stripe_fee_percent_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'float', 'name' => $setting_key, 'value' => $option, 'placeholder' => "1.5", 'suffix' => "%"));
		}

		function setting_webshop_stripe_fee_currency_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'float', 'name' => $setting_key, 'value' => $option, 'placeholder' => "1.8", 'suffix' => get_option('setting_webshop_currency', 'SEK')));
		}

	function settings_webshop_order_swish_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Webshop", 'lang_webshop')." - ".__("Swish", 'lang_webshop'));
	}

		function setting_webshop_swish_company_number_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'number', 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_swish_company_prefix_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('name' => $setting_key, 'value' => $option, 'xtra' => "maxlength='3'"));
		}

		function setting_webshop_swish_merchant_number_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'number', 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_swish_certificate_root_file_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			$description = '';

			if($option == '')
			{
				$description = sprintf(__("The file should be a %s file.", 'lang_webshop'), ".pem");
			}

			echo get_media_library(array('name' => $setting_key, 'value' => $option, 'description' => $description));
		}

		function setting_webshop_swish_certificate_file_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			$description = '';

			if($option == '')
			{
				$description = sprintf(__("The file should be a %s file.", 'lang_webshop'), ".pem"); // cert / pem / p12
			}

			echo get_media_library(array('name' => $setting_key, 'value' => $option, 'description' => $description));
		}

		function setting_webshop_swish_key_file_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			$description = '';

			if($option == '')
			{
				$description = sprintf(__("The file should be a %s file.", 'lang_webshop'), ".key");
			}

			echo get_media_library(array('name' => $setting_key, 'value' => $option, 'description' => $description));
		}

	function settings_webshop_order_confirmation_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);

		echo settings_header($setting_key, __("Webshop", 'lang_webshop')." - ".__("Order Confirmation", 'lang_webshop'));
	}

		function setting_webshop_order_confirmation_buyer_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 'no');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_order_confirmation_buyer_sms_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 'no');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_order_confirmation_admin_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 'no');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));
		}

		function setting_webshop_order_confirmation_email_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key);

			echo show_textfield(array('type' => 'email', 'name' => $setting_key, 'value' => $option, 'placeholder' => get_bloginfo('admin_email')));
		}

		function setting_webshop_order_user_change_status_callback()
		{
			$setting_key = get_setting_key(__FUNCTION__);
			$option = get_option($setting_key, 'yes');

			echo show_select(array('data' => get_yes_no_for_select(), 'name' => $setting_key, 'value' => $option));
		}

	function setting_range_min_default_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);
		$option = get_option($setting_key, 10);

		echo show_textfield(array('type' => 'number', 'name' => $setting_key, 'value' => $option, 'xtra' => "min='0' max='100'", 'suffix' => "%", 'description' => __("If no lower value is entered in a range, this percentage is used to calculate the lower end of the range", 'lang_webshop')));
	}

	function setting_range_choices_callback()
	{
		$setting_key = get_setting_key(__FUNCTION__);
		$option = get_option($setting_key);

		echo show_textfield(array('name' => $setting_key, 'value' => $option, 'placeholder' => '1-50,50-100,1000+'));
	}

	function get_count_message($post_type)
	{
		global $wpdb;

		$count_message = "";

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." AS postmeta_status ON ".$wpdb->posts.".ID = postmeta_status.post_id AND postmeta_status.meta_key = %s INNER JOIN ".$wpdb->postmeta." AS postmeta_testmode ON ".$wpdb->posts.".ID = postmeta_testmode.post_id AND postmeta_testmode.meta_key = %s WHERE post_type = %s AND post_status = %s AND post_password = '' AND postmeta_status.meta_value IN ('quoted', 'ordered', 'paid') AND postmeta_testmode.meta_value = %s", $this->meta_prefix.'order_status', $this->meta_prefix.'test_mode', $post_type, 'publish', 'no'));
		$rows = $wpdb->num_rows;

		if($rows > 0)
		{
			$count_message = " <span class='update-plugins'><span>".$rows."</span></span>";
		}

		return $count_message;
	}

	function admin_init()
	{
		global $menu, $submenu, $pagenow;

		if(is_array($menu))
		{
			foreach($menu as $key => $menu_item)
			{
				if(isset($menu_item[2]))
				{
					switch($menu_item[2])
					{
						case 'edit.php?post_type='.$this->post_type_products:
							if(isset($submenu[$menu_item[2]]))
							{
								$count_message = $this->get_count_message($this->post_type_orders);

								if($count_message != '')
								{
									foreach($submenu[$menu_item[2]] as $submenu_key => $submenu_item)
									{
										if(isset($submenu[$menu_item[2]][$submenu_key][2]) && $submenu[$menu_item[2]][$submenu_key][2] == 'edit.php?post_type='.$this->post_type_orders)
										{
											$submenu[$menu_item[2]][$submenu_key][0] .= $count_message;
											break;
										}
									}

									if(!preg_match("/update-plugins/i", $menu[$key][0]))
									{
										$menu[$key][0] .= $count_message;
										break;
									}
								}
							}
						break;
					}
				}
			}
		}

		/*switch($pagenow)
		{
			case 'edit.php':
				$post_type = check_var('post_type');

				switch($post_type)
				{
					case $this->post_type_orders:
						update_user_meta(get_current_user_id(), 'meta_webshop_viewed_'.$post_type, current_time('mysql'));
					break;
				}
			break;
		}*/

		if(function_exists('wp_add_privacy_policy_content'))
		{
			$content = sprintf(__("When searching we store information in the so called %s in the visiting browser. This data is only used on the site to remember what was last saved and not sent forward to the server unless the visitor fullfills an inquiry. Then the information is sent along with the form to distribute the inquiry to the correct recipients.", 'lang_webshop'), 'localStorage');

			wp_add_privacy_policy_content(__("Webshop", 'lang_webshop'), $content);
		}
	}

	function filter_is_file_used($arr_used)
	{
		global $wpdb;

		$result = $wpdb->get_results($wpdb->prepare("SELECT post_id FROM ".$wpdb->postmeta." WHERE (meta_key LIKE %s AND meta_value LIKE %s OR meta_key = %s AND meta_value = %s)", $this->meta_prefix.'product_image', "%".$arr_used['id']."%", $this->meta_prefix.'categories', $arr_used['id']));
		$rows = $wpdb->num_rows;

		if($rows > 0)
		{
			$arr_used['amount'] += $rows;

			foreach($result as $r)
			{
				if($arr_used['example'] != '')
				{
					break;
				}

				$arr_used['example'] = admin_url("post.php?action=edit&post=".$r->post_id);
			}
		}

		return $arr_used;
	}

	function is_a_webshop_meta_value($data)
	{
		if($data['value'] != '')
		{
			if($data['key'] == "products" && count($data['value']) > 0)
			{
				return true;
			}

			else
			{
				$post_id = $this->get_document_types(array('select' => "ID", 'where_key' => "post_name = %s", 'where_value' => $data['key'], 'limit' => "0, 1"));

				if($post_id > 0)
				{
					return true;
				}
			}
		}

		return false;
	}

	function get_product_types()
	{
		return [
			'' => "-- ".__("Choose Here", 'lang_webshop')." --",
			'digital' => __("Digital", 'lang_webshop'),
			'physical' => __("Physical", 'lang_webshop'),
		];
	}

	function filter_fields_array($post_id, &$fields_array, $type)
	{
		switch($fields_array['type'])
		{
			case 'categories':
				$arr_categories = $this->get_categories_for_select(array('include_on' => $type));

				switch($type)
				{
					case 'products':
						$fields_array['type'] = 'select';
						$fields_array['multiple'] = true;
						$fields_array['attributes']['size'] = get_select_size(array('count' => count($arr_categories)));
					break;
				}

				$fields_array['options'] = $arr_categories;
			break;

			case 'content':
				$post_document_max_length = get_post_meta($post_id, $this->meta_prefix.'document_max_length', true);

				if($post_document_max_length > 0)
				{
					$arr_attributes['maxlength'] = $post_document_max_length;
				}
			break;

			case 'product_type':
				$fields_array['type'] = 'select';
				$fields_array['options'] = $this->get_product_types();
				$fields_array['multiple'] = false;
			break;

			case 'location':
				$arr_locations = [];
				get_post_children(array('post_type' => $this->post_type_location, 'post_status' => ''), $arr_locations);

				$fields_array['options'] = $arr_locations;
				$fields_array['multiple'] = true;
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
				$fields_array['attributes']['size'] = get_select_size(array('count' => count($arr_locations)));
			break;

			case 'select':
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);

				if(!isset($fields_array['options']) || !is_array($fields_array['options']))
				{
					do_log("Options are needed: ".var_export($fields_array, true));
				}
			break;

			case 'custom_categories':
			case 'education':
			case 'overlay':
			case 'page':
			case 'select3':
			case 'social':
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;

			case 'description':
			case 'text':
			case 'textarea':
			case 'phone':
			case 'clock':
			case 'checkbox':
			case 'color':
			case 'event':
			//case 'file_advanced':
			case 'categories':
			case 'categories_v2':
			case 'number':
			case 'price':
			case 'size':
			case 'stock':
			case 'cart_max':
				$fields_array['attributes']['placeholder'] = get_post_meta($post_id, $this->meta_prefix.'document_placeholder', true);
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;

			case 'address':
			case 'local_address':
				$fields_array['attributes']['placeholder'] = get_post_meta_or_default($post_id, $this->meta_prefix.'document_placeholder', true, __("Street 123, City", 'lang_webshop'));
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;

			case 'clock':
				$fields_array['attributes']['placeholder'] = get_post_meta_or_default($post_id, $this->meta_prefix.'document_placeholder', true, "18.00-03.00");
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;

			case 'email':
				$fields_array['attributes']['placeholder'] = get_post_meta($post_id, $this->meta_prefix.'document_placeholder', true); //, get_placeholder_email()
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;

			case 'interval':
				$fields_array['attributes']['placeholder'] = get_post_meta_or_default($post_id, $this->meta_prefix.'document_placeholder', true, "5-25");
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;

			case 'phone':
				$fields_array['attributes']['placeholder'] = get_post_meta_or_default($post_id, $this->meta_prefix.'document_placeholder', true, __("001-888-342-324", 'lang_webshop'));
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;

			case 'url':
				$fields_array['attributes']['placeholder'] = get_post_meta_or_default($post_id, $this->meta_prefix.'document_placeholder', true, get_site_url());
				$fields_array['desc'] = get_post_meta($post_id, $this->meta_prefix.'document_description', true);
			break;
		}
	}

	function set_interval_amount($result)
	{
		foreach($result as $r)
		{
			$post_id = $r->ID;

			$post_custom_type = get_post_meta($post_id, $this->meta_prefix.'document_type', true);

			if($post_custom_type == 'interval')
			{
				$this->interval_amount++;
			}
		}
	}

	function increase_count()
	{
		$this->interval_count++;
	}

	function add_interval_type($key, $value)
	{
		$this->arr_interval_type_data[$key] = $value;
	}

	function has_equal_amount($post_title, $name_choose_here)
	{
		$out = "";

		if($this->interval_count == $this->interval_amount)
		{
			$arr_data = array(
				'' => $name_choose_here,
			);

			$setting_range_choices = get_option('setting_range_choices');

			if($setting_range_choices != '')
			{
				foreach(array_map('trim', explode(",", $setting_range_choices)) as $option)
				{
					$arr_data[str_replace("+", "-", $option)] = $option;
				}
			}

			else
			{
				$this->calculate_range($arr_data);
			}

			$out = show_select(array('data' => $arr_data, 'name' => 'interval_range', 'text' => $post_title, 'value' => check_var('interval_range', 'char')));

			if(count($this->arr_interval_type_data) > 1)
			{
				$out .= show_select(array('data' => $this->arr_interval_type_data, 'name' => 'interval_type', 'text' => implode("/", $this->arr_interval_type_data), 'value' => check_var('interval_type', 'char')));
			}

			else
			{
				$out .= input_hidden(array('name' => 'interval_type', 'value' => $this->arr_interval_type_data[0][0]));
			}
		}

		return $out;
	}

	function calculate_range(&$arr_data)
	{
		$range_steps = 8;

		$range_step = ceil(($this->range_max - $this->range_min) / $range_steps / 10) * 10;

		for($i = 0; $i < $range_steps; $i++)
		{
			$start = $i * $range_step;
			$end = $start + $range_step;
			$range_span = $start." - ".$end;

			$is_last = $i == ($range_steps - 1);

			$arr_data[str_replace(" ", "", $range_span)] = $range_span.($is_last ? "+" : "");
		}
	}

	function set_range($value_min)
	{
		if($this->range_min == '' || $value_min < $this->range_min)
		{
			$this->range_min = $value_min;
		}

		if($this->range_max == '' || $value_min > $this->range_max)
		{
			$this->range_max = $value_min;
		}
	}

	function get_location_order($data = [])
	{
		global $wpdb;

		if(!isset($data['parent'])){	$data['parent'] = 0;}

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_parent = %s AND ID IN('".implode("','", $data['array'])."')", $this->post_type_location, $data['parent']));

		foreach($result as $r)
		{
			$location_id = $r->ID;

			$post_meta = get_post_meta($location_id, $this->meta_prefix.'location_hidden', true);

			if($post_meta != 'yes')
			{
				$this->arr_locations[] = $location_id;
			}

			$this->get_location_order(array('parent' => $location_id, 'array' => $data['array']));
		}
	}

	/* Admin */
	/*function confirm_payment($data = [])
	{
		global $obj_form;

		if(!isset($data['paid'])){		$data['paid'] = 0;}

		if(!isset($data['user_id']))
		{
			if(is_user_logged_in())
			{
				$data['user_id'] = get_current_user_id();
			}

			else
			{
				if(!isset($obj_form))
				{
					$obj_form = new mf_form();
				}

				$data['user_id'] = $obj_form->get_meta(array('id' => $data['answer_id'], 'meta_key' => 'user_id'));
			}
		}

		if($data['paid'] > 0 && $data['user_id'] > 0)
		{
			if($data['paid'] > 0)
			{
				$meta_key = 'profile_webshop_payment';
				$meta_value = get_the_author_meta($meta_key, $data['user_id']);

				if($meta_value > date("Y-m-d"))
				{
					$meta_value = date("Y-m-d", strtotime($meta_value." +12 month"));
				}

				else
				{
					$meta_value = date("Y-m-d", strtotime("+12 month"));
				}

				update_user_meta($data['user_id'], $meta_key, $meta_value);
			}

			else
			{
				do_log("The payment wasn't done correctly (".var_export($data, true).")");
			}
		}

		else
		{
			$name_webshop = __("Webshop", 'lang_webshop');

			do_log(sprintf("Something was missing when a user paid for access to %s (%s)", $name_webshop, var_export($data, true)));
		}
	}*/

	function admin_menu()
	{
		global $wpdb;

		$menu_root = 'mf_webshop/';
		$menu_start = "edit.php?post_type=".$this->post_type_products;
		$menu_capability = 'edit_posts';

		$name_webshop = __("Webshop", 'lang_webshop');

		if(IS_EDITOR)
		{
			add_menu_page($name_webshop, $name_webshop, $menu_capability, $menu_start, '', 'dashicons-cart', 21);

			$menu_title = __("Products", 'lang_webshop');
			add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, $menu_start);

			$menu_title = " - ".__("Categories", 'lang_webshop');
			add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, "edit.php?post_type=".$this->post_type_categories);

			$menu_title = " - ".__("Variations", 'lang_webshop');
			add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, "edit.php?post_type=".$this->post_type_variations);

			if($this->get_post_name_for_type('custom_categories') != '')
			{
				$menu_title = " - ".__("Custom Categories", 'lang_webshop');
				add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, "edit.php?post_type=".$this->post_type_custom_categories);
			}

			if($this->get_post_name_for_type('location') != '')
			{
				$menu_title = " - ".__("Location", 'lang_webshop');
				add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, "edit.php?post_type=".$this->post_type_location);
			}

			$menu_title = __("Filters", 'lang_webshop');
			add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, "edit.php?post_type=".$this->post_type_document_type);

			$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s LIMIT 0, 1", $this->post_type_orders));

			if($wpdb->num_rows > 0)
			{
				$menu_title = __("Orders", 'lang_webshop');
				add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, "edit.php?post_type=".$this->post_type_orders);

				$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' LIMIT 0, 1", $this->post_type_orders, 'publish'));

				if($wpdb->num_rows > 0)
				{
					$menu_title = " - ".__("Export", 'lang_webshop');
					add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, $menu_root."export/index.php");

					$menu_title = __("Statistics", 'lang_webshop');
					add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, $menu_root."stats/index.php");
				}
			}
		}

		else
		{
			add_menu_page($name_webshop, $name_webshop, $menu_capability, $menu_start, '', 'dashicons-cart', 21);
		}

		if(IS_ADMINISTRATOR)
		{
			$menu_title = __("Settings", 'lang_webshop');
			add_submenu_page($menu_start, $menu_title, $menu_title, $menu_capability, admin_url("options-general.php?page=settings_mf_base#settings_webshop"));
		}
	}

	function filter_sites_table_pages($arr_pages)
	{
		$arr_pages[$this->post_type_products] = array(
			'icon' => "fas fa-shopping-cart",
			'title' => __("Products", 'lang_webshop'),
		);

		return $arr_pages;
	}

	// Same as in MF Health
	function update_rwmb_post_meta($post_id, $meta_key, $meta_value)
	{
		global $wpdb;

		$updated = false;

		/* Delete old connections */
		$wpdb->query($wpdb->prepare("DELETE FROM ".$wpdb->postmeta." WHERE post_id = '%d' AND meta_key = %s AND meta_value NOT IN('".implode("','", $meta_value)."')", $post_id, $meta_key));

		if($wpdb->num_rows > 0)
		{
			$updated = true;
		}

		/* Insert new connections */
		foreach($meta_value as $value)
		{
			$wpdb->get_results($wpdb->prepare("SELECT meta_id FROM ".$wpdb->postmeta." WHERE post_id = '%d' AND meta_key = %s AND meta_value = '%d'", $post_id, $meta_key, $value));

			if($wpdb->num_rows == 0)
			{
				$wpdb->query($wpdb->prepare("INSERT INTO ".$wpdb->postmeta." SET post_id = '%d', meta_key = %s, meta_value = '%d'", $post_id, $meta_key, $value));

				if($wpdb->num_rows > 0)
				{
					$updated = true;
				}
			}
		}

		return $updated;
	}

	function rwmb_meta_boxes($meta_boxes)
	{
		global $wpdb;

		$post_id = isset($_GET['post']) ? intval($_GET['post']) : (isset($_POST['post_ID']) ? intval($_POST['post_ID']) : 0);

		$post_type = $post_parent = "";

		if($post_id > 0)
		{
			$post_type = get_post_type($post_id);
			$post_parent = get_post_field('post_parent', $post_id);
		}

		else
		{
			global $post;

			if(isset($post->post_type))
			{
				$post_type = $post->post_type;
			}

			else if(isset($_GET['post_type']))
			{
				$post_type = $_GET['post_type'];
			}
		}

		switch($post_type)
		{
			case $this->post_type_products:
				$fields_info = $fields_settings = $fields_searchable = $fields_public = $fields_single = []; //$fields_quick = $fields_properties = 

				/*$arr_yes_no = get_yes_no_for_select();

				$fields_settings[] = array(
					'name' => __("Searchable", 'lang_webshop'),
					'id' => $this->meta_prefix.'searchable',
					'type' => 'select',
					'options' => $arr_yes_no,
				);*/

				$arr_categories = $this->get_categories_for_select(array('add_choose_here' => false, 'include_on' => 'products'));
				$count_temp = count($arr_categories);

				if($count_temp > 0)
				{
					$meta_description = "";

					$result = $this->get_post_type_info(array('type' => 'categories'));

					if(isset($result->post_title))
					{
						$meta_title = $result->post_title;

						$meta_description = get_post_meta($result->ID, $this->meta_prefix.'document_description', true);
					}

					else
					{
						$meta_title = __("Categories", 'lang_webshop');
					}

					$data_temp = array(
						'name' => $meta_title,
						'id' => $this->meta_prefix.'category',
						'type' => 'select',
						'options' => $arr_categories,
						'multiple' => true,
						'attributes' => array(
							'size' => get_select_size(array('count' => $count_temp)),
						),
						'desc' => $meta_description,
					);

					$fields_settings[] = $data_temp;
				}

				$arr_data_variations = [];
				get_post_children(array('post_type' => $this->post_type_variations), $arr_data_variations);
				$count_temp = count($arr_data_variations);

				if($count_temp > 0)
				{
					$data_temp = array(
						'name' => __("Variations", 'lang_webshop'),
						'id' => $this->meta_prefix.'variation',
						'type' => 'select',
						'options' => $arr_data_variations,
						'multiple' => true,
						'attributes' => array(
							'size' => get_select_size(array('count' => $count_temp)),
						),
					);

					$fields_settings[] = $data_temp;
				}

				/*$meta_description = "";

				$result = $this->get_post_type_info(array('type' => 'file_advanced'));

				if(isset($result->post_title))
				{
					$meta_title = $result->post_title;

					$meta_description = get_post_meta($result->ID, $this->meta_prefix.'document_description', true);
				}

				else
				{
					$meta_title = ;
				}*/

				$fields_settings[] = array(
					'name' => __("Image", 'lang_webshop'),
					'id' => $this->meta_prefix.'product_image',
					'type' => 'file_advanced',
					'max_file_uploads' => 0,
					'mime_type' => 'image',
					//'desc' => $meta_description,
				);

				$arr_data = [];
				get_post_children(array('add_choose_here' => false, 'post_type' => $this->post_type_products, 'exclude' => [$post_id]), $arr_data);

				$fields_settings[] = array(
					'name' => __("Related Products", 'lang_webshop'),
					'id' => $this->meta_prefix.'related_products',
					'type' => 'select',
					'options' => $arr_data,
					'multiple' => true,
					'attributes' => array(
						'size' => get_select_size(array('count' => count($arr_data))),
					),
				);

				$fields_settings[] = array(
					'name' => __("Parent Products", 'lang_webshop'),
					'id' => $this->meta_prefix.'parent_products',
					'type' => 'select',
					'options' => $arr_data,
					'multiple' => true,
					'attributes' => array(
						'size' => get_select_size(array('count' => count($arr_data))),
					),
				);

				$arr_checkout_information_for_select = $this->get_checkout_information_for_select();

				$fields_settings[] = array(
					'name' => __("Checkout Information", 'lang_webshop'),
					'id' => $this->meta_prefix.'product_checkout_information',
					'type' => 'select',
					'options' => $arr_checkout_information_for_select,
					'multiple' => true,
					'attributes' => array(
						'size' => get_select_size(array('count' => count($arr_checkout_information_for_select))),
					),
				);

				$arr_doc_types_ignore = array('heading', 'label', 'categories', 'categories_v2', 'divider');

				$result = $this->get_document_types(array('select' => "ID, post_title, post_name, post_parent", 'order' => "menu_order ASC"));

				foreach($result as $r)
				{
					$post_id_temp = $r->ID;
					$post_title_temp = esc_attr($r->post_title);
					$post_name_temp = $r->post_name;
					$post_parent_temp = $r->post_parent;

					$post_custom_type = get_post_meta($post_id_temp, $this->meta_prefix.'document_type', true);

					if($post_custom_type != '' && substr($post_custom_type, 0, 6) != 'group_' && !in_array($post_custom_type, $arr_doc_types_ignore))
					{
						$arr_attributes = [];

						if($post_parent_temp > 0)
						{
							$parent_name = $this->get_document_types(array('select' => "post_name", 'where_key' => "ID = '%d'", 'where_value' => $post_parent_temp, 'limit' => "0, 1"));

							$arr_attributes['connect_to'] = $this->meta_prefix.$parent_name;
						}

						$post_document_searchable = get_post_meta($post_id_temp, $this->meta_prefix.'document_searchable', true);
						$post_document_public = get_post_meta($post_id_temp, $this->meta_prefix.'document_public', true);
						$post_document_public_single = get_post_meta($post_id_temp, $this->meta_prefix.'document_public_single', true);
						//$post_document_quick = get_post_meta($post_id_temp, $this->meta_prefix.'document_quick', true);
						//$post_document_property = get_post_meta($post_id_temp, $this->meta_prefix.'document_property', true);

						/*$post_document_input_required = get_post_meta($post_id_temp, $this->meta_prefix.'document_input_required', true);

						if($post_document_input_required == 'yes')
						{
							$arr_attributes['required'] = true;
						}*/

						$post_document_alt_text = get_post_meta($post_id_temp, $this->meta_prefix.'document_alt_text', true);
						$post_document_default = get_post_meta($post_id_temp, $this->meta_prefix.'document_default', true);
						$post_document_display_on_categories = get_post_meta($post_id_temp, $this->meta_prefix.'document_display_on_categories', false);

						if(is_array($post_document_display_on_categories) && count($post_document_display_on_categories) > 0)
						{
							$arr_attributes['condition_type'] = 'show_this_if';
							$arr_attributes['condition_selector'] = $this->meta_prefix.'category';
							$arr_attributes['condition_value'] = $post_document_display_on_categories;
						}

						$fields_array = array(
							'post_id' => $post_id_temp,
							'name' => $post_title_temp,
							'alt_text' => $post_document_alt_text,
							'id' => $this->meta_prefix.$post_name_temp,
							'type' => $post_custom_type,
							'std' => $post_document_default,
							'attributes' => $arr_attributes,
						);

						$this->filter_fields_array($post_id_temp, $fields_array, 'products');

						if($post_document_public_single == 'yes')
						{
							$fields_single[] = $fields_array;
						}

						/*else if($post_document_property == 'yes')
						{
							$fields_properties[] = $fields_array;
						}*/

						/*else if($post_document_quick == 'yes')
						{
							$fields_quick[] = $fields_array;
						}*/

						else if($post_document_searchable == 'yes')
						{
							$fields_searchable[] = $fields_array;
						}

						else if($post_document_public == 'yes')
						{
							$fields_public[] = $fields_array;
						}

						else
						{
							$fields_info[] = $fields_array;
						}
					}
				}

				if(count($fields_info) > 0)
				{
					$meta_boxes[] = array(
						'id' => $this->meta_prefix.'information',
						'title' => __("Information", 'lang_webshop'),
						'post_types' => array($this->post_type_products),
						//'context' => 'side',
						'priority' => 'low',
						'fields' => $fields_info,
					);
				}

				if(count($fields_settings) > 0)
				{
					$meta_boxes[] = array(
						'id' => $this->meta_prefix.'settings',
						'title' => __("Settings", 'lang_webshop'),
						'post_types' => array($this->post_type_products),
						'context' => 'side',
						'priority' => 'low',
						'fields' => $fields_settings,
					);
				}

				if(count($fields_searchable) > 0)
				{
					$meta_boxes[] = array(
						'id' => $this->meta_prefix.'searchable',
						'title' => __("Searchable", 'lang_webshop'),
						'post_types' => array($this->post_type_products),
						'context' => 'side',
						'priority' => 'low',
						'fields' => $fields_searchable,
					);
				}

				if(count($fields_public) > 0)
				{
					$meta_boxes[] = array(
						'id' => $this->meta_prefix.'public',
						'title' => __("Results", 'lang_webshop'),
						'post_types' => array($this->post_type_products),
						'context' => 'side',
						'priority' => 'low',
						'fields' => $fields_public,
					);
				}

				if(count($fields_single) > 0)
				{
					$meta_boxes[] = array(
						'id' => $this->meta_prefix.'single',
						'title' => __("Contact Info", 'lang_webshop'),
						'post_types' => array($this->post_type_products),
						'context' => 'side',
						'priority' => 'low',
						'fields' => $fields_single,
					);
				}

				/*if(count($fields_quick) > 0)
				{
					$meta_boxes[] = array(
						'id' => $this->meta_prefix.'quick',
						'title' => __("Quick Info", 'lang_webshop'),
						'post_types' => array($this->post_type_products),
						//'context' => 'side',
						'priority' => 'low',
						'fields' => $fields_quick,
					);
				}*/

				/*if(count($fields_properties) > 0)
				{
					$meta_boxes[] = array(
						'id' => $this->meta_prefix.'properties',
						'title' => __("Properties", 'lang_webshop'),
						'post_types' => array($this->post_type_products),
						//'context' => 'side',
						'priority' => 'low',
						'fields' => $fields_properties,
					);
				}*/
			break;

			case $this->post_type_document_type:
				$default_type = $default_searchable = $default_public = $default_public_single = 'no'; //$default_quick = $default_property = 

				$arr_yes_no = get_yes_no_for_select();

				$post_id = check_var('post');

				if(!($post_id > 0))
				{
					$last_id = $this->get_document_types(array('select' => "ID", 'order' => "post_date DESC", 'limit' => "0, 1"));

					$default_type = get_post_meta_or_default($last_id, $this->meta_prefix.'document_type', true, $default_type);
					$default_searchable = get_post_meta_or_default($last_id, $this->meta_prefix.'document_searchable', true, $default_searchable);
					$default_public = get_post_meta_or_default($last_id, $this->meta_prefix.'document_public', true, $default_public);
					$default_public_single = get_post_meta_or_default($last_id, $this->meta_prefix.'document_public_single', true, $default_public_single);
					//$default_quick = get_post_meta_or_default($last_id, $this->meta_prefix.'document_quick', true, 'no');
					//$default_property = get_post_meta_or_default($last_id, $this->meta_prefix.'document_property', true, 'no');
				}

				$arr_fields = array(
					array(
						'name' => __("Type", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_type',
						'type' => 'select',
						'options' => $this->get_types_for_select(),
						'std' => $default_type,
					),
					array(
						'name' => __("Max Length", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_max_length',
						'type' => 'number',
						'attributes' => array(
							'condition_type' => 'show_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => 'content',
						),
					),
					array(
						'type' => 'divider',
					),
					array(
						'name' => __("Searchable", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_searchable',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => $default_searchable,
						'attributes' => array(
							'condition_type' => 'show_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"heading", "checkbox", "categories", "categories_v2", "custom_categories", "event", "number", "price", "size", "stock", "interval", "location", "address", "local_address", "container_start", "container_end"',
						),
					),
					array(
						'name' => " - ".__("Required", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_searchable_required',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => 'no',
						'attributes' => array(
							'condition_type' => 'show_this_if',
							'condition_selector' => $this->meta_prefix.'document_searchable',
							'condition_value' => 'yes',
						),
					),
					array(
						'name' => __("Results", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_public',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => $default_public,
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"categories_v2", "description", "color", "gps", "overlay"',
						),
					),
					array(
						'name' => __("Contact Info", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_public_single',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => $default_public_single,
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"categories_v2", "description", "color", "gps", "overlay"',
						),
					),
					/*array(
						'name' => __("Quick Info", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_quick',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => $default_quick,
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"categories_v2", "description", "color", "gps", "overlay"',
						),
					),
					array(
						'name' => __("Properties", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_property',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => $default_property,
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"categories_v2", "description", "color", "gps", "overlay"',
						),
					),
					array(
						'name' => " - ".__("Required", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_input_required',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => 'no',
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"categories_v2", "description", "color", "gps", "overlay", "heading", "categories", "categories_v2", "event", "container_start", "container_end", "file_advanced", "event", "coordinates", "divider"',
						),
					),*/
				);

				$arr_categories = $this->get_categories_for_select(array('include_on' => 'products', 'add_choose_here' => false));
				$count_temp = count($arr_categories);

				if($count_temp > 1)
				{
					$arr_fields[] = array(
						'type' => 'divider',
					);

					$arr_fields[] = array(
						'name' => __("Display on Categories", 'lang_webshop'),
						'id' => $this->meta_prefix.'document_display_on_categories',
						'type' => 'select',
						'options' => $arr_categories,
						'multiple' => true,
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"categories", "categories_v2", "description", "container_start", "container_end"',
							'size' => get_select_size(array('count' => $count_temp)),
						),
					);
				}

				$arr_fields[] = array(
					'type' => 'divider',
				);

				/*$arr_data_symbols = $this->get_symbols_for_select();

				if(count($arr_data_symbols) > 1)
				{
					$arr_fields[] = array(
						'name' => __("Symbol", 'lang_webshop')." (<a href='//fontawesome.com/icons'>".__("Ref", 'lang_webshop')."</a>)",
						'id' => $this->meta_prefix.'document_symbol',
						'type' => 'select',
						'options' => $arr_data_symbols,
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"description", "color", "gps", "container_start", "container_end"',
						),
					);
				}

				else
				{
					$arr_fields[] = array(
						'name' => __("Symbol", 'lang_webshop')." (<a href='//fontawesome.com/icons'>".__("Ref", 'lang_webshop')."</a>)",
						'id' => $this->meta_prefix.'document_symbol',
						'type' => 'text',
						'attributes' => array(
							'condition_type' => 'hide_this_if',
							'condition_selector' => $this->meta_prefix.'document_type',
							'condition_value' => '"description", "color", "gps", "container_start", "container_end"',
						),
					);
				}

				$arr_fields[] = array(
					'name' => __("Alternate text", 'lang_webshop'),
					'id' => $this->meta_prefix.'document_alt_text',
					'type' => 'text',
					'attributes' => array(
						'condition_type' => 'hide_this_if',
						'condition_selector' => $this->meta_prefix.'document_type',
						'condition_value' => '"description", "color", "gps", "container_start", "container_end"',
					),
				);*/

				$arr_fields[] = array(
					'name' => __("Default value", 'lang_webshop'),
					'id' => $this->meta_prefix.'document_default',
					'type' => 'text', // textarea
					// Same as document_searchable
					'attributes' => array(
						'condition_type' => 'show_this_if',
						'condition_selector' => $this->meta_prefix.'document_type',
						'condition_value' => '"checkbox", "categories", "custom_categories", "number", "price", "size", "stock", "interval", "location", "address", "local_address", "container_start", "container_end"',
					),
				);

				$arr_fields[] = array(
					'name' => __("Placeholder", 'lang_webshop'),
					'id' => $this->meta_prefix.'document_placeholder',
					'type' => 'text',
					'attributes' => array(
						'condition_type' => 'hide_this_if',
						'condition_selector' => $this->meta_prefix.'document_type',
						'condition_value' => '"description", "color", "gps", "container_start", "container_end"',
					),
				);

				/*$arr_fields[] = array(
					'name' => __("Description", 'lang_webshop'),
					'id' => $this->meta_prefix.'document_description',
					'type' => 'text',
					'attributes' => array(
						'condition_type' => 'hide_this_if',
						'condition_selector' => $this->meta_prefix.'document_type',
						'condition_value' => '"description", "color", "gps", "container_start", "container_end"',
					),
				);*/

				$meta_boxes[] = array(
					'id' => $this->meta_prefix.'settings',
					'title' => __("Settings", 'lang_webshop'),
					'post_types' => array($this->post_type_document_type),
					//'context' => 'side',
					'priority' => 'low',
					'fields' => $arr_fields,
				);

				/*$meta_boxes[] = array(
					'id' => $this->meta_prefix.'order',
					'title' => __("Settings", 'lang_webshop'),
					'post_types' => array($this->post_type_document_type),
					'context' => 'side',
					'priority' => 'low',
					'fields' => array(
						array(
							'name' => __("Order number", 'lang_webshop'),
							'id' => $this->meta_prefix.'document_type_order',
							'type' => 'number',
						),
					)
				);*/
			break;

			case $this->post_type_categories:
				$default_value = 'no';

				$arr_yes_no = get_yes_no_for_select();

				if(!($post_id > 0))
				{
					$last_id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s ORDER BY post_date DESC LIMIT 0, 1", $this->post_type_categories));

					if($last_id > 0)
					{
						$default_value = get_post_meta_or_default($last_id, $this->meta_prefix.'connect_new_products', true, 'no');
					}
				}

				$arr_fields = array(
					array(
						'name' => __("Background Color", 'lang_webshop'),
						'id' => $this->meta_prefix.'category_background_color',
						'type' => 'color',
					),
					array(
						'name' => __("Icon", 'lang_webshop'),
						'id' => $this->meta_prefix.'category_icon',
						'type' => 'select',
						'options' => $this->get_symbols_for_select(),
					),
					array(
						'name' => __("Color", 'lang_webshop'),
						'id' => $this->meta_prefix.'category_icon_color',
						'type' => 'color',
					),
					array(
						'name' => sprintf(__("Connect to new %s", 'lang_webshop'), strtolower(__("Product", 'lang_webshop'))),
						'id' => $this->meta_prefix.'connect_new_products',
						'type' => 'select',
						'options' => $arr_yes_no,
						'std' => $default_value,
					),
				);

				if(is_plugin_active("mf_calendar/index.php"))
				{
					$arr_include_on = $this->get_include_on_for_select();

					$arr_fields[] = array(
						'name' => __("Include on", 'lang_webshop'),
						'id' => $this->meta_prefix.'include_on',
						'type' => 'select',
						'options' => $arr_include_on,
						'multiple' => true,
						'attributes' => array(
							'size' => get_select_size(array('count' => count($arr_include_on))),
						),
					);

					$arr_fields[] = array(
						'name' => __("Event Max Length", 'lang_webshop'),
						'id' => $this->meta_prefix.'event_max_length',
						'type' => 'number',
						'attributes' => array(
							'min' => 0,
						),
					);
				}

				$meta_boxes[] = array(
					'id' => $this->meta_prefix.'categories',
					'title' => __("Settings", 'lang_webshop'),
					'post_types' => array($this->post_type_categories),
					'context' => 'side',
					'priority' => 'low',
					'fields' => $arr_fields,
				);
			break;

			/*case $this->post_type_orders:
				$meta_boxes[] = array(
					'id' => $this->meta_prefix.'orders',
					'title' => __("Settings", 'lang_webshop'),
					'post_types' => array($this->post_type_orders),
					'context' => 'side',
					'priority' => 'low',
					'fields' => array(
						array(
							'name' => __("Order Status", 'lang_webshop'),
							'id' => $this->meta_prefix.'order_status',
							'type' => 'select',
							'options' => $this->get_order_status_for_select(),
						),
					),
				);
			break;*/

			case $this->post_type_custom_categories:
				$meta_boxes[] = array(
					'id' => $this->meta_prefix.'custom_categories',
					'title' => __("Settings", 'lang_webshop'),
					'post_types' => array(),
					'context' => 'normal',
					'priority' => 'low',
					'fields' => array(
						array(
							'name' => __("Filters", 'lang_webshop'),
							'id' => $this->meta_prefix.'document_type',
							'type' => 'select',
							'options' => $this->get_document_types_for_select(array('include' => 'custom_categories')),
						),
						array(
							'name' => __("Image", 'lang_webshop'),
							'id' => $this->meta_prefix.'image',
							'type' => 'file_advanced',
							'max_file_uploads' => 1,
							'mime_type' => 'image',
						),
						array(
							'name' => __("Affect Heading", 'lang_webshop'),
							'id' => $this->meta_prefix.'affect_heading',
							'type' => 'select',
							'options' => get_yes_no_for_select(array('add_choose_here' => true)),
						),
					)
				);
			break;

			case $this->post_type_location:
				$arr_yes_no = get_yes_no_for_select();

				$meta_boxes[] = array(
					'id' => $this->meta_prefix.'location',
					'title' => __("Settings", 'lang_webshop'),
					'post_types' => array($this->post_type_location),
					'context' => 'side',
					'priority' => 'low',
					'fields' => array(
						array(
							'name' => __("Hidden", 'lang_webshop'),
							'id' => $this->meta_prefix.'location_hidden',
							'type' => 'select',
							'options' => $arr_yes_no,
							'std' => 'no',
						),
					)
				);
			break;

			case $this->post_type_customers:
				$meta_boxes[] = array(
					'id' => $this->meta_prefix.'settings',
					'title' => __("Settings", 'lang_webshop'),
					'post_types' => array($this->post_type_customers),
					//'context' => 'side',
					'priority' => 'low',
					'fields' => array(
						array(
							'name' => __("Customer No", 'lang_webshop'),
							'id' => $this->meta_prefix.'customer_no',
							'type' => 'number',
						),
					)
				);
			break;
		}

		return $meta_boxes;
	}

	function rwmb_enqueue_scripts()
	{
		$setting_range_min_default = get_option_or_default('setting_range_min_default', 10);

		mf_enqueue_script('script_webshop_meta', plugin_dir_url(__FILE__)."script_meta.js", array('range_min_default' => $setting_range_min_default));
	}

	function restrict_manage_posts()
	{
		global $post_type;

		if(isset($post_type))
		{
			if(substr($post_type, 0, strlen($this->post_type_products)) == $this->post_type_products)
			{
				$location_post_name = $this->get_post_name_for_type('location');

				if($location_post_name != '')
				{
					$strFilterLocation = check_var('strFilterLocation');

					$arr_data = [];
					get_post_children(array('post_type' => $this->post_type_location, 'post_status' => '', 'add_choose_here' => true), $arr_data);

					if(count($arr_data) > 2)
					{
						echo show_select(array('data' => $arr_data, 'name' => 'strFilterLocation', 'value' => $strFilterLocation));
					}
				}
			}

			else if(substr($post_type, 0, strlen($this->post_type_document_type)) == $this->post_type_document_type)
			{
				$strFilterPlacement = check_var('strFilterPlacement');

				echo show_select(array('data' => $this->get_doc_types_for_select(), 'name' => 'strFilterPlacement', 'value' => $strFilterPlacement));
			}

			else if(substr($post_type, 0, strlen($this->post_type_orders)) == $this->post_type_orders)
			{
				$strFilterStatus = check_var('strFilterStatus');
				$intFilterProductID = check_var('intFilterProductID');
				$strFilterCheckoutInformation = check_var('strFilterCheckoutInformation');

				echo show_select(array('data' => $this->get_order_status_for_select(['choose_here_text' => __("Status", 'lang_webshop')]), 'name' => 'strFilterStatus', 'value' => $strFilterStatus));
 
				$arr_data = [];
				get_post_children(array('choose_here_text' => __("Product", 'lang_webshop'), 'post_type' => $this->post_type_products), $arr_data);

				echo show_select(array('data' => $arr_data, 'name' => 'intFilterProductID', 'value' => $intFilterProductID));

				echo show_select(array('data' => $this->get_checkout_information_for_select(['choose_here_text' => __("Checkout Information", 'lang_webshop'), 'exclude' => 'required']), 'name' => 'strFilterCheckoutInformation', 'value' => $strFilterCheckoutInformation));
			}
		}
	}

	function pre_get_posts($wp_query)
	{
		global $post_type, $pagenow;

		if($pagenow == 'edit.php' && $post_type != '')
		{
			if(substr($post_type, 0, strlen($this->post_type_products)) == $this->post_type_products)
			{
				$location_post_name = $this->get_post_name_for_type('location');

				if($location_post_name != '')
				{
					$strFilterLocation = check_var('strFilterLocation');

					if($strFilterLocation != '')
					{
						$wp_query->query_vars['meta_query'] = array(
							array(
								'key' => $this->meta_prefix.$location_post_name,
								'value' => $strFilterLocation,
								'compare' => '=',
							),
						);
					}
				}
			}

			else if(substr($post_type, 0, strlen($this->post_type_document_type)) == $this->post_type_document_type)
			{
				$strFilterPlacement = check_var('strFilterPlacement');

				if($strFilterPlacement != '')
				{
					$wp_query->query_vars['meta_query'] = array(
						array(
							'key' => $this->meta_prefix.'document_'.$strFilterPlacement,
							'value' => 'yes',
							'compare' => '=',
						),
					);
				}
			}

			else if(substr($post_type, 0, strlen($this->post_type_orders)) == $this->post_type_orders)
			{
				$strFilterStatus = check_var('strFilterStatus');
				$intFilterProductID = check_var('intFilterProductID');
				$strFilterCheckoutInformation = check_var('strFilterCheckoutInformation');

				$meta_query = array();

				if($strFilterStatus != '')
				{
					$meta_query[] = array(
						'key' => $this->meta_prefix.'order_status',
						'value' => $strFilterStatus,
						'compare' => '=',
					);
				}

				if($intFilterProductID > 0)
				{
					$id = (string)(int)$intFilterProductID; // sanitize: force numeric, then back to string
					$len = strlen($id);
					$meta_query[] = array(
						'key' => $this->meta_prefix.'products',
						'value' => '"id";s:'.$len.':"'.$id.'";',
						'compare' => 'LIKE',
					);
				}

				if($strFilterCheckoutInformation != '')
				{
					$meta_query[] = array(
						'key' => $this->meta_prefix.'checkout_name_'.$strFilterCheckoutInformation,
						'compare_key' => 'LIKE',
						'value' => '',
						'compare' => '!=',
					);
				}

				if(!empty($meta_query))
				{
					if(count($meta_query) > 1)
					{
						$meta_query['relation'] = 'AND'; // or 'OR', depending on what you want
					}

					$wp_query->query_vars['meta_query'] = $meta_query;
				}

				// Has to be decrypted first
				/*$wp_query->query_vars['meta_query'] = array(
					array(
						'key' => $this->meta_prefix.'first_name',
						'value' => 'yes',
						'compare' => '=',
					),
				);*/

				//do_log(__FUNCTION__.": ".$wp_query->request);
			}
		}
	}

	function the_title($post_title, $post_id) // This can all be removed later
	{
		global $wpdb;

		// Only touch this in wp-admin, on the list table for our post type
		if(!is_admin() || !function_exists('get_current_screen'))
		{
			return $post_title;
		}

		$screen = get_current_screen();

		if($screen && $screen->id === 'edit-'.$this->post_type_orders && $screen->post_type === $this->post_type_orders)
		{
			$post = get_post($post_id);

			if($post && $post->post_type === $this->post_type_orders && substr($post_title, 0, 1) == "#")
			{
				//$post_title = "#".$post_id." ";
				$post_title = "";

				$obj_encryption = new mf_encryption(__CLASS__);
				$this->order_details = [];

				$this->order_cart_hash = get_post_meta($post_id, $this->meta_prefix.'cart_hash', true);

				foreach($this->arr_meta_keys as $meta_key)
				{
					$this->order_details[$meta_key] = get_post_meta($post_id, $this->meta_prefix.$meta_key, true);

					if($this->order_details[$meta_key] != '')
					{
						$this->order_details[$meta_key] = $obj_encryption->decrypt($this->order_details[$meta_key], md5($this->order_cart_hash));
					}
				}

				if($this->order_details['first_name'] != '' || $this->order_details['last_name'] != '')
				{
					$post_title .= $this->order_details['first_name']." ".$this->order_details['last_name'];

					$wpdb->query($wpdb->prepare("UPDATE ".$wpdb->posts." SET post_title = %s WHERE ID = '%d'", $post_title, $post_id));
				}
			}
		}

		return $post_title;
	}

	function page_row_actions($arr_actions, $post)
	{
		switch($post->post_type)
		{
			case $this->post_type_orders:
				$post_status = get_post_status($post->ID);

				unset($arr_actions['edit']);

				switch($post_status)
				{
					case 'draft':
						if(isset($arr_actions['view']))
						{
							$arr_actions['view'] = "<a href='".$this->get_order_url($post->ID)."'>".__("View", 'lang_webshop')."</a>";
						}
					break;

					case 'publish':
						unset($arr_actions['trash']);

						if(isset($arr_actions['view']))
						{
							$arr_actions['view'] = "<a href='".$this->get_order_url($post->ID)."'>".__("View", 'lang_webshop')."</a>";
						}
					break;
				}
			break;
		}

		return $arr_actions;
	}

	function posts_orderby($orderby_statement, $wp_query)
	{
		global $wpdb;

		if($wp_query->is_main_query() && check_var('orderby') == '')
		{
			switch($wp_query->get('post_type'))
			{
				case $this->post_type_orders:
					$orderby_statement = $wpdb->posts.".post_date DESC";
				break;
			}
		}

		return $orderby_statement;
	}

	function column_header($columns)
	{
		global $post_type, $obj_font_icons;

		do_action('load_font_awesome');

		switch($post_type)
		{
			case $this->post_type_categories:
				unset($columns['date']);

				$columns['category_background_color'] = __("Background", 'lang_webshop');
				$columns['category_icon'] = __("Icon", 'lang_webshop');
				$columns['products'] = __("Products", 'lang_webshop');
				$columns['connect_new_products'] = sprintf(__("Connect to new %s", 'lang_webshop'), strtolower(__("Product", 'lang_webshop')));

				if(is_plugin_active("mf_calendar/index.php"))
				{
					$columns['include_on'] = __("Include on", 'lang_webshop');
				}
			break;

			case $this->post_type_products:
				if(!isset($obj_font_icons))
				{
					$obj_font_icons = new mf_font_icons();
				}

				unset($columns['date']);

				if($this->has_categories(array('include_on' => 'products')) > 0)
				{
					$columns['category'] = __("Categories", 'lang_webshop');
				}

				$arr_data_variations = [];
				get_post_children(array('post_type' => $this->post_type_variations), $arr_data_variations);

				if(count($arr_data_variations) > 0)
				{
					$columns['variation'] = __("Variations", 'lang_webshop');
				}

				$arr_columns = array('price', 'stock', 'cart_max', 'product_type');

				foreach($arr_columns as $column)
				{
					$result = $this->get_post_type_info(array('type' => $column));

					if(isset($result->post_title))
					{
						$columns[$column] = $result->post_title;
					}
				}

				/*$arr_columns = array('location', 'local_address', 'email', 'phone'); //'address', 'event'
				$arr_columns_admin = array('email', 'phone');

				foreach($arr_columns as $column)
				{
					if(!in_array($column, $arr_columns_admin) || IS_ADMINISTRATOR)
					{
						$result = $this->get_post_type_info(array('type' => $column));

						if(isset($result->post_title))
						{
							$column_title = $result->post_title;

							$column_icon = get_post_meta($result->ID, $this->meta_prefix.'document_symbol', true);

							if($column_icon != '')
							{
								$column_title = $obj_font_icons->get_symbol_tag(array('symbol' => $column_icon, 'class' => "fa-lg", 'title' => $column_title));
							}

							$columns[$column] = $column_title;
						}
					}
				}*/

				$columns['relations'] = __("Relation", 'lang_webshop');
			break;

			case $this->post_type_variations:
				unset($columns['date']);

				$columns['products'] = __("Products", 'lang_webshop');
			break;

			case $this->post_type_custom_categories:
				unset($columns['date']);

				$columns['document_type'] = __("Filters", 'lang_webshop');
				$columns['image'] = __("Image", 'lang_webshop');
				$columns['affect_heading'] = __("Affect Heading", 'lang_webshop');
			break;

			case $this->post_type_document_type:
				unset($columns['date']);

				$columns['type'] = __("Type", 'lang_webshop');
				$columns['settings'] = __("Settings", 'lang_webshop');

				if($this->has_categories(array('include_on' => 'products')) > 1)
				{
					$columns['display_on_categories'] = __("Display on Categories", 'lang_webshop');
				}
			break;

			case $this->post_type_orders:
				$columns['products'] = __("Products", 'lang_webshop');
				$columns['details'] = __("Details", 'lang_webshop');
				$columns['order_status'] = __("Status", 'lang_webshop');
				$columns['payment_method'] = __("Payment", 'lang_webshop');
				$columns['total_sum'] = __("Total", 'lang_webshop');

				if(get_option('setting_webshop_tax_display') == 'yes')
				{
					$columns['total_tax'] = __("Tax", 'lang_webshop');
				}

				if(get_option('setting_webshop_order_confirmation_buyer') == 'yes')
				{
					$columns['order_confirmation_buyer_sent'] = __("Confirmation", 'lang_webshop');
				}
			break;

			case $this->post_type_location:
				unset($columns['date']);

				$columns['location_hidden'] = "<i class='fa fa-eye-slash fa-lg'></i>";

				if($this->get_post_name_for_type('location') != '')
				{
					$columns['products'] = __("Products", 'lang_webshop');
				}
			break;
		}

		return $columns;
	}

	function column_cell($column, $post_id)
	{
		global $wpdb, $post, $obj_font_icons;

		switch($post->post_type)
		{
			case $this->post_type_categories:
				switch($column)
				{
					case 'category_background_color':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						if($post_meta != '')
						{
							echo "<i class='fas fa-circle fa-lg' style='color: ".$post_meta."'></i>";
						}
					break;

					case 'category_icon':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						if($post_meta != '')
						{
							if(!isset($obj_font_icons))
							{
								$obj_font_icons = new mf_font_icons();
							}

							echo $obj_font_icons->get_symbol_tag(array('symbol' => $post_meta, 'class' => "category_".$post_id." fa-lg"));
						}
					break;

					case 'products':
						$product_amount = $wpdb->get_var($wpdb->prepare("SELECT COUNT(post_id) FROM ".$wpdb->postmeta." WHERE meta_key = '".$this->meta_prefix."category' AND meta_value = '%d'", $post_id));

						echo $product_amount;
					break;

					case 'connect_new_products':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						echo "<i class='fa ".($post_meta == 'yes' ? "fa-check green" : "fa-times red")." fa-lg'></i>";
					break;

					case 'include_on':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, false);

						if(is_array($post_meta) && count($post_meta) > 0)
						{
							$arr_include_on = $this->get_include_on_for_select();

							$out_temp = "";

							foreach($post_meta as $value)
							{
								$out_temp .= ($out_temp != '' ? ", " : "").$arr_include_on[$value];
							}

							echo $out_temp;
						}
					break;
				}
			break;

			case $this->post_type_products:
				switch($column)
				{
					case 'category':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, false);
						$count_temp = count($post_meta);

						if($count_temp > 0)
						{
							$count_limit = 3;

							echo "<div class='category_icon nowrap'>";

								if(!isset($obj_font_icons))
								{
									$obj_font_icons = new mf_font_icons();
								}

								for($i = 0; $i < $count_temp; $i++)
								{
									$category_id = $post_meta[$i];
									$category_title = get_the_title($category_id);

									if($i >= $count_limit)
									{
										echo " +".($count_temp - $count_limit);

										break;
									}

									else
									{
										$post_category_icon = get_post_meta($category_id, $this->meta_prefix.'category_icon', true);

										if($post_category_icon != '')
										{
											echo ($i > 0 ? " " : "").$obj_font_icons->get_symbol_tag(array('symbol' => $post_category_icon, 'title' => $category_title, 'class' => "category_".$category_id." fa-lg"));
										}

										else
										{
											echo ($i > 0 ? ", " : "").$category_title;
										}
									}
								}

							echo "</div>";
						}
					break;

					case 'variation':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, false);
						$count_temp = count($post_meta);

						if($count_temp > 0)
						{
							$count_limit = 3;

							for($i = 0; $i < $count_temp; $i++)
							{
								$category_id = $post_meta[$i];
								$category_title = get_the_title($category_id);

								if($i >= $count_limit)
								{
									echo " +".($count_temp - $count_limit);

									break;
								}

								else
								{
									echo ($i > 0 ? ", " : "").$category_title;
								}
							}
						}
					break;

					case 'price':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true);

						if($post_meta != '')
						{
							echo $this->display_price(array('price' => $post_meta, 'suffix' => true));
						}
					break;

					case 'stock':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true); 

						if($post_meta != '')
						{
							$product_amount_in_carts = $this->get_amount_in_carts($post_id);
							$product_amount_left = ($post_meta - $product_amount_in_carts);

							echo $product_amount_left;

							if($post_meta > $product_amount_left)
							{
								echo " / ".$post_meta;
							}
						}
					break;

					case 'cart_max':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true); 

						if($post_meta > 0)
						{
							echo $post_meta;
						}
					break;

					case 'product_type':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true); 

						if($post_meta != '')
						{
							echo $this->get_product_types()[$post_meta];
						}
					break;

					/*case 'location':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, false);
						$count_temp = count($post_meta);

						if($count_temp > 0)
						{
							for($i = 0; $i < $count_temp; $i++)
							{
								echo ($i > 0 ? ", " : "").get_the_title($post_meta[$i]);
							}
						}
					break;

					case 'address':
					case 'local_address':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true);

						echo $post_meta;
					break;

					case 'email':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true);

						echo "<a href='mailto:".$post_meta."'>".$post_meta."</a>";
					break;

					case 'phone':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true);

						echo "<a href='".format_phone_no($post_meta)."'>".$post_meta."</a>";
					break;

					case 'event':
						$post_name = $this->get_post_name_for_type($column);
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$post_name, true);

						if(is_plugin_active("mf_calendar/index.php"))
						{
							$obj_calendar = new mf_calendar();
							echo $obj_calendar->get_amount_of_posts_for_td($post_meta);
						}

						else
						{
							do_log("MF Calendar does not seam to be activated");
						}
					break;*/

					case 'relations':
						$arr_relation_types = array(
							'related_products' => __("Related Products", 'lang_webshop'),
							'parent_products' => __("Parent Products", 'lang_webshop'),
						);

						foreach($arr_relation_types as $meta_key => $meta_name)
						{
							$arr_post_meta = get_post_meta($post_id, $this->meta_prefix.$meta_key, false);

							if(count($arr_post_meta) > 0)
							{
								switch($meta_key)
								{
									case 'related_products':
										$icon_class = "fas fa-link";
									break;

									case 'parent_products':
										$icon_class = "fas fa-project-diagram";
									break;
								}

								$icon_title = $meta_name.": ";

								$i = 0;

								foreach($arr_post_meta as $post_id_temp)
								{
									$icon_title .= ($i > 0 ? ", " : "").get_the_title($post_id_temp);

									$i++;
								}

								echo "<i class='".$icon_class." fa-lg' title='".$icon_title."'></i> ";
							}
						}
					break;
				}
			break;

			case $this->post_type_variations:
				switch($column)
				{
					case 'products':
						$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE post_type = %s AND meta_key = %s AND meta_value = '%d'", $this->post_type_products, $this->meta_prefix.'variation', $post_id));

						if($wpdb->num_rows > 0)
						{
							echo $wpdb->num_rows;
						}
					break;
				}
			break;

			case $this->post_type_custom_categories:
				switch($column)
				{
					case 'document_type':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						if($post_meta > 0)
						{
							echo get_the_title($post_meta);
						}
					break;

					case 'image':
						$post_meta = get_post_meta_file_src(array('post_id' => $post_id, 'meta_key' => $this->meta_prefix.$column, 'image_size' => 'thumbnail', 'single' => true));

						if($post_meta != '')
						{
							echo "<img src='".$post_meta."'>";
						}
					break;

					case 'affect_heading':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						if($post_meta != '')
						{
							echo "<i class='fa ".($post_meta == 'yes' ? "fa-check green" : "fa-times red")." fa-lg'></i>";
						}
					break;
				}
			break;

			case $this->post_type_document_type:
				switch($column)
				{
					case 'type':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.'document_'.$column, true);

						if($post_meta != '')
						{
							echo $this->get_types_for_select()[$post_meta];
						}
					break;

					case 'settings':
						$arr_doc_types = $this->get_doc_types_for_select(array('add_choose_here' => false));

						foreach($arr_doc_types as $key => $value)
						{
							switch($key)
							{
								case 'searchable':
									$post_icon = "fas fa-search";
								break;

								case 'public':
									$post_icon = "fas fa-list-alt";
								break;

								case 'public_single':
									$post_icon = "far fa-envelope";
								break;

								case 'quick':
									$post_icon = "fas fa-eye";
								break;

								case 'property':
									$post_icon = "fas fa-cog";
								break;

								/*case 'events':
									$post_icon = "far fa-calendar-alt";
								break;*/
							}

							$post_meta = get_post_meta($post_id, $this->meta_prefix.'document_'.$key, true);

							echo "<span class='fa-stack fa-2x' title='".$value."'>
								<i class='".$post_icon." grey fa-stack-1x'></i>
								<i class='fa ".($post_meta == 'yes' ? "fa-check green" : "fa-ban red")." fa-stack-1x'></i>
							</span>";

							switch($key)
							{
								case 'searchable':
									$hide = ($post_meta != 'yes');
									$post_meta = get_post_meta($post_id, $this->meta_prefix.'document_searchable_required', true);

									echo "<span class='fa-stack fa-2x'".($hide ? " style='visibility: hidden'" : "")." title='".__("Required", 'lang_webshop')." (".__("Searchable", 'lang_webshop').")'>
										<i class='fa fa-asterisk grey fa-stack-1x'></i>
										<i class='fa ".($post_meta == 'yes' ? "fa-check green" : "fa-ban red")." fa-stack-1x'></i>
									</span>";
								break;

								case 'property':
									$post_document_type = get_post_meta($post_id, $this->meta_prefix.'document_type', true);

									$hide = (in_array($post_document_type, array('categories_v2', 'description', 'color', 'gps', 'overlay', 'heading', 'categories', 'event', 'file_advanced', 'event', 'coordinates', 'divider', 'education')));
									//$post_meta = get_post_meta($post_id, $this->meta_prefix.'document_input_required', true);

									echo "<span class='fa-stack fa-2x'".($hide ? " style='visibility: hidden'" : "")." title='".__("Required", 'lang_webshop')." (".__("Input", 'lang_webshop').")'>
										<i class='fa fa-asterisk grey fa-stack-1x'></i>";

										//<i class='fa ".($post_meta == 'yes' ? "fa-check green" : "fa-ban red")." fa-stack-1x'></i>

									echo "</span>";
								break;
							}
						}
					break;

					case 'display_on_categories':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.'document_'.$column, false);

						if(count($post_meta) > 0)
						{
							$i = 0;

							foreach($post_meta as $category_id)
							{
								echo ($i > 0 ? ", " : "").get_the_title($category_id);

								$i++;
							}
						}

						else
						{
							echo __("All", 'lang_webshop');
						}
					break;
				}
			break;

			case $this->post_type_orders:
				switch($column)
				{
					case 'products':
						$arr_post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						if(is_array($arr_post_meta) && count($arr_post_meta) > 0)
						{
							foreach($arr_post_meta as $arr_product)
							{
								if(isset($arr_product['id']) && $arr_product['id'] > 0)
								{
									echo "<p>".get_the_title($arr_product['id']).": ".$arr_product['amount']."</p>";
								}

								else
								{
									echo "<p>".__("Nothing in the cart so far", 'lang_webshop')."</p>";
								}
							}
						}
					break;

					case 'details':
						$obj_encryption = new mf_encryption(__CLASS__);
						$this->order_details = [];

						$this->order_cart_hash = get_post_meta($post_id, $this->meta_prefix.'cart_hash', true);

						foreach($this->arr_meta_keys as $meta_key)
						{
							$this->order_details[$meta_key] = get_post_meta($post_id, $this->meta_prefix.$meta_key, true);

							if($this->order_details[$meta_key] != '')
							{
								$this->order_details[$meta_key] = $obj_encryption->decrypt($this->order_details[$meta_key], md5($this->order_cart_hash));
							}
						}

						/*if($this->order_details['first_name'] != '' || $this->order_details['last_name'] != '')
						{
							echo "<p>".$this->order_details['first_name']." ".$this->order_details['last_name']."</p>";
						}*/

						if($this->order_details['contact_email'] != '')
						{
							echo "<a href='mailto:".$this->order_details['contact_email']."' title='".$this->order_details['contact_email']."'><i class='fa fa-paper-plane fa-lg'></i></a> ";
						}

						if($this->order_details['contact_phone'] != '')
						{
							echo "<a href='".format_phone_no($this->order_details['contact_phone'])."' title='".$this->order_details['contact_phone']."'><i class='fa fa-phone fa-lg'></i></a> ";
						}

						if($this->order_details['address_street'] != '' || $this->order_details['address_zip'] != '' || $this->order_details['address_city'] != '')
						{
							echo "<i class='fa fa-home blue fa-lg' title='".$this->order_details['address_street'].", ".$this->order_details['address_zip']." ".$this->order_details['address_city']."'></i> ";
						}
					break;

					case 'order_status':
						if(get_post_status($post_id) != 'draft')
						{
							$order_status = get_post_meta($post_id, $this->meta_prefix.'order_status', true);

							switch($order_status)
							{
								case 'unknown':
								case 'cancelled':
								case 'failed':
								case 'wrong_amount':
									echo $this->get_order_status(array('order_id' => $post_id));
								break;

								default:
									$test_mode = get_post_meta($post_id, $this->meta_prefix.'test_mode', true);

									if($test_mode != 'no')
									{
										echo "<span class='color_red nowrap'><i class='fa fa-exclamation-triangle yellow'></i> ".__("Test Mode", 'lang_webshop')."</span>";
									}

									else
									{
										echo $this->get_order_status(array('order_id' => $post_id));
									}
								break;
							}
						}
					break;

					case 'payment_method':
						if(get_post_status($post_id) != 'draft')
						{
							$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

							echo $this->get_payment_method_name($post_meta);
						}
					break;

					case 'total_sum':
					case 'total_tax':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						if($post_meta > 0)
						{
							$paid_currency = get_post_meta($post_id, $this->meta_prefix.'paid_currency', true);
							$paid_tax_display = get_post_meta_or_default($post_id, $this->meta_prefix.'paid_tax_display', true, get_option('setting_webshop_tax_display', 'yes'));

							$paid_tax_display_prefix = ($paid_tax_display == 'yes' ? __("excl. tax", 'lang_webshop') : __("incl. tax", 'lang_webshop'));

							echo $post_meta." ".$paid_currency." ".$paid_tax_display_prefix;
						}
					break;

					case 'order_confirmation_buyer_sent':
						if(get_post_status($post_id) != 'draft')
						{
							$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

							if(isset($_GET['btnConfirmationBuyerSend']) && wp_verify_nonce($_REQUEST['_wpnonce_confirmation_buyer_send'], 'confirmation_buyer_send_'.$post_id) && !($post_meta > DEFAULT_DATE))
							{
								$return_url = $this->get_order_url($post_id);
								$order_cart_hash = get_post_meta($post_id, $this->meta_prefix.'cart_hash', true);

								$obj_encryption = new mf_encryption(__CLASS__);
								$this->order_details = [];

								foreach($this->arr_meta_keys as $meta_key)
								{
									$this->order_details[$meta_key] = get_post_meta($post_id, $this->meta_prefix.$meta_key, true);

									if($this->order_details[$meta_key] != '')
									{
										$this->order_details[$meta_key] = $obj_encryption->decrypt($this->order_details[$meta_key], md5($order_cart_hash));
									}
								}

								$this->send_confirmation_buyer(['post_id' => $post_id, 'return_url' => $return_url]);

								$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);
							}

							if($post_meta > DEFAULT_DATE)
							{
								echo format_date($post_meta);
							}

							else
							{
								echo "<i class='fa fa-times red'></i>
								<div class='row-actions'>
									<a href='".wp_nonce_url("edit.php?post_type=".$this->post_type_orders."&paged=".check_var('paged', 'int', true, 1)."&btnConfirmationBuyerSend", 'confirmation_buyer_send_'.$post_id, '_wpnonce_confirmation_buyer_send')."'".make_link_confirm().">".__("Send", 'lang_webshop')."</a>
								</div>";
							}
						}
					break;
				}
			break;

			case $this->post_type_location:
				switch($column)
				{
					case 'location_hidden':
						$post_meta = get_post_meta($post_id, $this->meta_prefix.$column, true);

						if($post_meta == 'yes')
						{
							echo "<i class='fa fa-eye-slash fa-lg'></i>";
						}
					break;

					case 'products':
						$result = $this->get_products_from_location($post_id);
						$count_temp = count($result);

						if($count_temp > 0)
						{
							echo "<a href='".admin_url("edit.php?s&post_type=".$this->post_type_products."&strFilterLocation=".$post_id)."'>".$count_temp."</a>";
						}
					break;
				}
			break;
		}
	}

	function get_page_template($post_id)
	{
		global $wpdb;

		return $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE ID = '%d' AND post_type = %s AND meta_key = %s GROUP BY ID LIMIT 0, 1", $post_id, 'page', '_wp_page_template'));
	}

	function display_post_states($post_states, $post)
	{
		global $wpdb;

		$arr_page_types = array(
			'mf/webshopsearch' => __("Shop", 'lang_webshop'),
			'mf/webshopcart' => __("Cart", 'lang_webshop'),
		);

		foreach($arr_page_types as $handle => $label)
		{
			if(has_block($handle, $post))
			{
				list($prefix, $type) = explode("/", $handle);

				$post_states[$this->meta_prefix.$type] = $label;
			}
		}

		return $post_states;
	}

	function save_post($post_id, $post, $update)
	{
		global $wpdb;

		if($post->post_type == $this->post_type_products)
		{
			if($update == true)
			{
				//delete_user_meta(get_current_user_id(), 'meta_webshop_reminder_sent');
			}

			else
			{
				$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE post_type = %s AND post_status = %s AND post_password = '' AND meta_key = '".$this->meta_prefix."connect_new_products' AND meta_value = 'yes' GROUP BY ID", $this->post_type_categories, 'publish'));

				foreach($result as $r)
				{
					$category_id = $r->ID;

					add_post_meta($post_id, $this->meta_prefix.'category', $category_id);
				}
			}
		}
	}

	function wp_trash_post($post_id)
	{
		$post_type = get_post_type($post_id);

		if($post_type == $this->post_type_products)
		{
			$event_post_name = $this->get_post_name_for_type('event');

			if($event_post_name != '')
			{
				$calendar_id = get_post_meta($post_id, $this->meta_prefix.$event_post_name, true);

				if($calendar_id > 0)
				{
					wp_trash_post($calendar_id);
				}
			}
		}
	}

	function get_list($data = [])
	{
		global $wpdb;

		if(!isset($data['output'])){	$data['output'] = 'array';}
		if(!isset($data['select'])){	$data['select'] = "ID";}
		if(!isset($data['order_by'])){	$data['order_by'] = "";}

		$query = $wpdb->prepare("SELECT ".$data['select']." FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s".($data['order_by'] != '' ? " ORDER BY ".$data['order_by'] : ""), $this->post_type_products, 'publish');

		switch($data['output'])
		{
			default:
			case 'array':
				return $wpdb->get_results($query);
			break;

			case 'value':
				return $wpdb->get_var($query);
			break;
		}
	}

	function rwmb_before_save_post($post_id)
	{
		global $post;

		if($post->post_type == $this->post_type_categories)
		{
			$post_meta_new = check_var($this->meta_prefix.'connect_new_products');
			$post_meta_old = get_post_meta($post_id, $this->meta_prefix.'connect_new_products', false);

			if($post_meta_new == 'yes' && $post_meta_new != $post_meta_old)
			{
				$result = $this->get_list();

				foreach($result as $r)
				{
					$product_id = $r->ID;

					$meta_key = $this->meta_prefix.'category';

					$arr_product_categories = get_post_meta($product_id, $meta_key, false);

					if(!in_array($post_id, $arr_product_categories))
					{
						add_post_meta($product_id, $meta_key, $post_id);
					}
				}
			}
		}
	}

	function get_post_types_ignore($array, $type)
	{
		if($type == 'index')
		{
			$array[] = $this->post_type_orders;
		}

		return $array;
	}

	function wp_sitemaps_post_types($post_types)
	{
		unset($post_types[$this->post_type_orders]);

		return $post_types;
	}

	function split_coordinates($in)
	{
		if($in != '')
		{
			return array_map('trim', explode(",", trim(trim($in, "("), ")")));
		}

		else
		{
			return array('', '');
		}
	}

	function rwmb_after_save_post($post_id)
	{
		if(get_post_type($post_id) == $this->post_type_products)
		{
			$coordinates_post_name = $this->get_post_name_for_type('coordinates');

			if($coordinates_post_name != '')
			{
				$post_coordinates = get_post_meta($post_id, $this->meta_prefix.$coordinates_post_name, true);

				if($post_coordinates == '')
				{
					$address_post_name = $this->get_post_name_for_type('local_address');

					if($address_post_name == '')
					{
						$address_post_name = $this->get_post_name_for_type('address');
					}

					if($address_post_name != '')
					{
						$post_location = get_post_meta($post_id, $this->meta_prefix.$address_post_name, true);

						if($post_location != '')
						{
							$post_coordinates = apply_filters('get_coordinates_from_location', $post_location);

							if($post_coordinates != '' && $post_coordinates != $post_location)
							{
								update_post_meta($post_id, $this->meta_prefix.$coordinates_post_name, $post_coordinates);
							}
						}
					}
				}

				if($post_coordinates != '')
				{
					list($latitude, $longitude) = $this->split_coordinates($post_coordinates);

					update_post_meta($post_id, $this->meta_prefix.'latitude', $latitude);
					update_post_meta($post_id, $this->meta_prefix.'longitude', $longitude);
				}
			}
		}
	}

	function pre_get_document_title($title)
	{
		if(is_singular($this->post_type_orders))
		{
			return __("Order Confirmation", 'lang_webshop')." - ".get_bloginfo('name');
		}

		return $title;
	}

	function wp_head()
	{
		global $post;

		$this->order_cart_hash = $this->get_cookie(false);

		if($this->order_cart_hash != '')
		{
			$post_id_cart = apply_filters('get_block_search', 0, 'mf/webshopcart');

			if($post_id_cart > 0 && (!isset($post->ID) || $post_id_cart != $post->ID))
			{
				//do_action('load_font_awesome');

				$plugin_include_url = plugin_dir_url(__FILE__);

				mf_enqueue_style('style_webshop_cart_icon', $plugin_include_url."style_cart_icon.css");
				mf_enqueue_script('script_webshop_cart_icon', $plugin_include_url."script_cart_icon.js", array(
					'ajax_url' => admin_url('admin-ajax.php'),
				));

				$this->footer_output .= "<a href='".get_the_permalink($post_id_cart)."' class='webshop_cart_icon hide' rel='nofollow'>"
					//."<i class='fa fa-shopping-cart fa-lg'></i>"
					.'<svg viewBox="0 0 24 24" fill="none">
						<g>
						<path id="Vector" d="M17 17C15.8954 17 15 17.8954 15 19C15 20.1046 15.8954 21 17 21C18.1046 21 19 20.1046 19 19C19 17.8954 18.1046 17 17 17ZM17 17H9.29395C8.83288 17 8.60193 17 8.41211 16.918C8.24466 16.8456 8.09938 16.7291 7.99354 16.5805C7.8749 16.414 7.82719 16.1913 7.73274 15.7505L5.27148 4.26465C5.17484 3.81363 5.12587 3.58838 5.00586 3.41992C4.90002 3.27135 4.75477 3.15441 4.58732 3.08205C4.39746 3 4.16779 3 3.70653 3H3M6 6H18.8732C19.595 6 19.9555 6 20.1978 6.15036C20.41 6.28206 20.5653 6.48862 20.633 6.729C20.7104 7.00343 20.611 7.34996 20.411 8.04346L19.0264 12.8435C18.9068 13.2581 18.8469 13.465 18.7256 13.6189C18.6185 13.7547 18.4772 13.861 18.317 13.9263C18.1361 14 17.9211 14 17.4921 14H7.73047M8 21C6.89543 21 6 20.1046 6 19C6 17.8954 6.89543 17 8 17C9.10457 17 10 17.8954 10 19C10 20.1046 9.10457 21 8 21Z" stroke="#333" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
						</g>
					</svg>'
					."<div>0</div>
				</a>";
			}
		}
	}

	function wp_footer()
	{
		if($this->footer_output != '')
		{
			echo $this->footer_output;
		}
	}

	function get_group_sync_addresses($arr_addresses, $sync_type)
	{
		global $wpdb;

		switch($sync_type)
		{
			case 'webshop_customers':
				$email_post_name = $this->get_post_name_for_type('email');

				if($email_post_name != '')
				{
					$result = $wpdb->get_results($wpdb->prepare("SELECT post_title, meta_value FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s WHERE post_type = %s AND post_status = %s AND post_password = '' AND meta_value != '' GROUP BY meta_value", $this->meta_prefix.$email_post_name, $this->post_type_products, 'publish'));

					foreach($result as $r)
					{
						$arr_addresses[] = array(
							'first_name' => $r->post_title,
							'sur_name' => "",
							'email' => $r->meta_value,
							'phone' => "",
						);
					}
				}
			break;
		}

		return $arr_addresses;
	}

	function get_tax($data)
	{
		$setting_webshop_tax_enter = get_option('setting_webshop_tax_enter', 'yes');
		$setting_webshop_tax_rate = get_option('setting_webshop_tax_rate', 25);

		if($setting_webshop_tax_enter == 'no')
		{
			$data['price'] = ($data['price'] * ($setting_webshop_tax_rate / 100));
		}

		else
		{
			$data['price'] = ($data['price'] - ($data['price'] / (1 + ($setting_webshop_tax_rate / 100))));
		}

		if($data['suffix'] == true)
		{
			$setting_webshop_currency = get_option('setting_webshop_currency', 'SEK');

			$data['price'] .= "&nbsp;".$setting_webshop_currency;
		}

		return $data['price'];
	}

	function api_webshop_cart_icon()
	{
		global $wpdb;

		$json_output = array(
			'success' => true,
			'product_amount' => 0,
		);

		$this->order_cart_hash = $this->get_cookie();

		$arr_products = $this->get_order_products();

		foreach($arr_products as $key => $arr_product)
		{
			$json_output['product_amount'] += $arr_product['amount'];
		}

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function get_timeline()
	{

	}

	function api_webshop_timeline()
	{
		global $wpdb;

		$json_output = array(
			'success' => true,
			'html' => "",
		);

		$product_id = check_var('product_id');
		$post_id_search = check_var('search_post_id');
		$post_id_cart = check_var('cart_post_id');
		$shop_has_addon = check_var('shop_has_addon');

		if($post_id_search > 0 || $post_id_cart > 0)
		{
			$cart_has_product = $cart_has_addons = false;

			if($post_id_search > 0)
			{
				$this->order_cart_hash = $this->get_cookie();

				$arr_products = $this->get_order_products();

				if(is_array($arr_products) && count($arr_products) > 0)
				{
					$cart_has_product = true;

					if($shop_has_addon)
					{
						foreach($arr_products as $key => $arr_product)
						{
							$product_parent = get_post_field('post_parent', $arr_product['id']);

							if($product_parent > 0)
							{
								$cart_has_addons = true;
								break;
							}

							else
							{
								$post_meta_parent_products = get_post_meta($arr_product['id'], $this->meta_prefix.'parent_products', false);

								if(count($post_meta_parent_products) > 0)
								{
									$cart_has_addons = true;
									break;
								}
							}
						}
					}
				}
			}

			$json_output['html'] .= $this->get_timeline_icons(['product_id' => $product_id, 'search_post_id' => $post_id_search, 'cart_has_product' => $cart_has_product, 'shop_has_addon' => $shop_has_addon, 'cart_has_addons' => $cart_has_addons, 'cart_post_id' => $post_id_cart]);
		}

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function add_to_cart($json_output, $product_id, $arr_variations = [])
	{
		global $wpdb;

		$this->order_cart_hash = $this->get_cookie();

		$arr_cart_values = $this->get_cart_values($product_id);

		if($arr_cart_values['is_allowed_to_buy'])
		{
			$price_post_name = $this->get_post_name_for_type('price');
			$product_price = get_post_meta($product_id, $this->meta_prefix.$price_post_name, true);

			$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

			if($wpdb->num_rows > 0)
			{
				foreach($result as $r)
				{
					$arr_products = get_post_meta_or_default($r->ID, $this->meta_prefix.'products', true, []);

					$product_amount_temp = 1;
					$was_in_array = false;

					foreach($arr_products as $key => $arr_product)
					{
						$arr_product_variations = isset($arr_product['variations']) ? $arr_product['variations'] : [];

						if(isset($arr_product['id']) && $arr_product['id'] == $product_id && $arr_product_variations == $arr_variations)
						{
							$product_amount_temp = ++$arr_products[$key]['amount'];

							$was_in_array = true;
							break;
						}
					}

					if($was_in_array == false)
					{
						$arr_new_product = array('id' => $product_id, 'price' => $product_price, 'amount' => $product_amount_temp);

						if(count($arr_variations) > 0)
						{
							$arr_new_product['variations'] = $arr_variations;
						}

						$arr_products[] = $arr_new_product;
					}

					$post_data = array(
						'ID' => $r->ID,
						'meta_input' => apply_filters('filter_meta_input', array(
							$this->meta_prefix.'products' => $arr_products,
						)),
					);

					if(wp_update_post($post_data) > 0)
					{
						$json_output['success'] = true;

						if(IS_SUPER_ADMIN)
						{
							if(!isset($json_output['debug']))
							{
								$json_output['debug'] = "";
							}

							$json_output['debug'] .= "Update: ".var_export($post_data, true);
						}

						$arr_cart_values = $this->get_cart_values($product_id);

						$trigger_reload = 'no';

						if($product_amount_temp == 1)
						{
							$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_parent = '%d' LIMIT 0, 1", $this->post_type_products, 'publish', $product_id));

							if($wpdb->num_rows > 0)
							{
								$trigger_reload = 'yes';
							}
						}

						$json_output['response_add_to_cart'] = array(
							'product_id' => $product_id,
							'product_amount' => $product_amount_temp,
							'product_amount_left' => $arr_cart_values['product_amount_left'],
							'is_allowed_to_buy' => $arr_cart_values['is_allowed_to_buy'],
							'is_allowed_to_buy_reason' => $arr_cart_values['is_allowed_to_buy_reason'],
							'trigger_reload' => $trigger_reload,
						);
					}

					else
					{
						$json_output['response_add_to_cart'] = array(
							'product_id' => $product_id,
							'text' => __("Try Again", 'lang_webshop'),
							'error' => sprintf(__("I could not update your cart with %d of %s", 'lang_webshop'), 1, get_the_title($product_id)),
						);
					}
				}
			}

			else
			{
				$arr_new_product = array('id' => $product_id, 'price' => $product_price, 'amount' => 1);

				if(count($arr_variations) > 0)
				{
					$arr_new_product['variations'] = $arr_variations;
				}

				$arr_products = [];
				$arr_products[] = $arr_new_product;

				$post_data = array(
					'post_type' => $this->post_type_orders,
					'post_status' => 'draft',
					'post_title' => $this->order_cart_hash,
					'meta_input' => apply_filters('filter_meta_input', array(
						$this->meta_prefix.'cart_hash' => $this->order_cart_hash,
						$this->meta_prefix.'products' => $arr_products,
					)),
				);

				$post_id = wp_insert_post($post_data);

				if($post_id > 0)
				{
					$json_output['success'] = true;

					if(IS_SUPER_ADMIN)
					{
						if(!isset($json_output['debug']))
						{
							$json_output['debug'] = "";
						}

						$json_output['debug'] .= "Insert: ".var_export($post_data, true);
					}

					$arr_cart_values = $this->get_cart_values($product_id);

					$json_output['response_add_to_cart'] = array(
						'product_id' => $product_id,
						'product_amount' => 1,
						'product_amount_left' => $arr_cart_values['product_amount_left'],
						'is_allowed_to_buy' => $arr_cart_values['is_allowed_to_buy'],
						'is_allowed_to_buy_reason' => $arr_cart_values['is_allowed_to_buy_reason'],
					);
				}

				else
				{
					$json_output['response_add_to_cart'] = array(
						'product_id' => $product_id,
						'text' => __("Try Again", 'lang_webshop'),
						'error' => sprintf(__("I could not add %d of %s to your cart", 'lang_webshop'), 1, get_the_title($product_id)),
					);
				}
			}
		}

		else
		{
			$json_output['response_add_to_cart'] = array(
				'product_id' => $product_id,
				'product_amount' => $arr_cart_values['product_in_cart'],
				'product_amount_left' => $arr_cart_values['product_amount_left'],
				'is_allowed_to_buy' => $arr_cart_values['is_allowed_to_buy'],
				'is_allowed_to_buy_reason' => $arr_cart_values['is_allowed_to_buy_reason'],
				'trigger_reload' => 'no', // This will reload the search page and show the visitor if stocks has run out or another reason for not being able to add to cart anymore
			);
		}

		return $json_output;
	}

	function get_product_data($data, &$json_output)
	{
		global $wpdb, $obj_form, $obj_font_icons;

		if(!isset($obj_font_icons))
		{
			$obj_font_icons = new mf_font_icons();
		}

		$is_single = false;

		$this->product_init(array('post' => $data['product'], 'single' => $is_single, 'single_image' => $data['single_image']));

		foreach($this->result as $r)
		{
			$this->meta_init(array('meta' => $r, 'single' => $is_single));

			$post_search = check_var($this->meta_name, 'char');

			$post_meta = '';

			switch($this->meta_type)
			{
				case 'categories':
				case 'categories_v2':
					$this->arr_category_id = $post_meta = get_post_meta($this->product_id, $this->meta_prefix.'category', false);

					if($post_search != '' && !in_array($post_search, $post_meta))
					{
						$this->show_in_result = false;

						break;
					}
				break;

				case 'file_advanced':
					$post_meta = get_post_meta_file_src(array('post_id' => $this->meta_id, 'meta_key' => $this->meta_prefix.$this->meta_name, 'is_image' => false));
				break;

				case 'location':
					$post_meta = get_post_meta($this->product_id, $this->meta_prefix.$this->meta_name, false);

					if(count($post_meta) == 0)
					{
						if($post_search != '')
						{
							$this->show_in_result = false;

							break;
						}
					}

					else
					{
						if($post_search != '' && !in_array($post_search, $post_meta))
						{
							$this->show_in_result = false;

							break;
						}

						$str_locations = "";

						foreach($post_meta as $location_id)
						{
							$str_locations .= ($str_locations != '' ? ", " : "").get_the_title($location_id);
						}

						if($data['show_location_in_data'] == true)
						{
							$this->product_data .= "<span class='".$this->meta_type."'>".$str_locations."</span>";
						}

						else
						{
							if($this->meta_public == 'no')
							{
								$this->product_location .= ($this->product_location != '' ? ", " : "")."<span class='".$this->meta_type."'>".$str_locations."</span>";
							}

							else
							{
								$post_meta = $str_locations;
							}
						}

						if($this->meta_public == 'no')
						{
							$post_meta = "";
						}
					}
				break;

				default:
					$post_meta = get_post_meta($this->product_id, $this->meta_prefix.$this->meta_name, true);

					if($post_meta == '')
					{
						if($post_search != '')
						{
							$this->show_in_result = false;

							break;
						}
					}

					else
					{
						switch($this->meta_type)
						{
							case 'address':
								if($post_search != '' && $post_search != $post_meta)
								{
									$this->show_in_result = false;

									break;
								}

								if($data['show_location_in_data'] == true)
								{
									$this->product_data .= "<span class='".$this->meta_type."'>".$post_meta."</span>";
								}

								if($this->meta_public == 'no')
								{
									$post_meta = "";
								}
							break;

							case 'checkbox':
								if($post_search != '' && $post_search != $post_meta)
								{
									$this->show_in_result = false;

									break;
								}

								$post_meta = $post_meta == 1 ? "<i class='fa fa-check green'></i>" : "";
							break;

							case 'clock':
								if($this->meta_public == 'yes')
								{
									if($this->meta_symbol != '')
									{
										$this->meta_symbol = $obj_font_icons->get_symbol_tag(array('symbol' => $this->meta_symbol));
									}

									$this->product_clock .= $this->meta_symbol.$post_meta;

									$post_meta = "";
								}
							break;

							case 'custom_categories':
								if($post_search != '' && $post_search != $post_meta)
								{
									$this->show_in_result = false;

									break;
								}
							break;

							case 'coordinates':
								$this->product_coordinates .= $post_meta;
								$this->product_map = $post_meta;

								$post_meta = "";
							break;

							case 'email':
								$this->product_has_email = true;
							break;

							case 'gps':
								$this->product_map = $post_meta;

								$post_meta = "";
							break;

							case 'interval':
								if($this->interval_type == $this->meta_name && $this->interval_range != '')
								{
									do_log(__FUNCTION__.": Has interval");

									/*list($post_meta_min, $post_meta_max) = $this->get_interval_min($post_meta);

									if(!$this->is_between(array('value' => array($post_meta_min, $post_meta_max), 'compare' => array($this->interval_range_min, $this->interval_range_max))))
									{
										$this->show_in_result = false;

										break;
									}*/
								}
							break;

							case 'local_address':
								if($post_search != '' && $post_search != $post_meta)
								{
									$this->show_in_result = false;

									break;
								}

								if($data['show_location_in_data'] == false)
								{
									$this->product_location .= ($this->product_location != '' ? ", " : "")."<span class='".$this->meta_type."'>".$post_meta."</span>";
								}

								if($this->meta_public == 'no')
								{
									$post_meta = "";
								}
							break;

							case 'number':
							case 'price':
							case 'size':
								if($this->meta_type == 'price' && $post_meta != '')
								{
									$this->product_price = $post_meta;
								}

								if($post_search != '')
								{
									if(strpos($post_search, "-"))
									{
										list($post_search_min, $post_search_max) = explode("-", $post_search);

										if($this->is_between(array('value' => array($post_meta), 'compare' => array($post_search_min, $post_search_max))))
										{
											$this->show_in_result = false;

											break;
										}
									}

									else
									{
										$post_meta_min = $post_meta_max = $post_meta;

										if($post_search < $post_meta_min || $post_search > $post_meta_max)
										{
											$this->show_in_result = false;

											break;
										}
									}
								}

								if($this->meta_type == 'number' && $this->number_amount == 1 || $this->meta_type == 'price' && $this->price_amount == 1 || $this->meta_type == 'size' && $this->size_amount == 1)
								{
									$this->product_data .= "<span class='".$this->meta_type."'>";

										if($this->meta_symbol != '')
										{
											$this->product_data .= $obj_font_icons->get_symbol_tag(array('symbol' => $this->meta_symbol, 'title' => $this->meta_title));
										}

										else
										{
											$this->product_data .= $this->meta_title.": ";
										}

										if($this->meta_type == 'price')
										{
											$this->product_data .= $this->display_price(array('price' => $post_meta));
										}

										else
										{
											$this->product_data .= $post_meta;
										}

									$this->product_data .= "</span>";

									$post_meta = "";
								}
							break;

							case 'page':
								$this->meta_title = get_the_title($post_meta);

								$post_meta = get_permalink($post_meta);
							break;

							case 'content':
							case 'description':
							case 'textarea':
								$this->product_has_content = true;

								if($this->product_url == '#')
								{
									$this->product_url = esc_url(get_permalink($this->product_id));
								}
							break;

							case 'cart_max':
							case 'overlay':
							case 'phone':
							case 'product_type':
							case 'social':
							case 'stock':
							case 'text':
							case 'url':
								//Do nothing
							break;

							default:
								$arr_filtered_meta_type = apply_filters('filter_webshop_meta_type', array('page' => 'list', 'meta_type' => $this->meta_type, 'post_meta' => $post_meta, 'meta_type_found' => false));

								if($arr_filtered_meta_type['meta_type_found'])
								{
									$post_meta = $arr_filtered_meta_type['post_meta'];
								}

								else
								{
									do_log("The type ".$this->meta_type." does not have a case (Product: ".$this->product_id." -> Meta: ".$this->meta_id." -> list)");
								}
							break;
						}
					}
				break;
			}

			$this->gather_product_meta(array(
				'public' => $this->meta_public,
				'title' => $this->meta_title,
				'meta' => $post_meta,
				'type' => $this->meta_type,
				'symbol' => $this->meta_symbol,
			));
		}

		if($this->show_in_result == true)
		{
			if($this->product_image != '')
			{
				$product_image = "<img src='".esc_url($this->product_image)."' alt='".esc_attr($this->product_title)."'>";
			}

			else
			{
				$product_image = apply_filters('get_image_fallback', "");
			}

			$product_category_id = 0;
			$product_category = "";

			$arr_categories = get_post_meta($this->product_id, $this->meta_prefix.'category', false);

			foreach($arr_categories as $category_id)
			{
				$product_category_id = $category_id;
				$product_category .= ($product_category != '' ? ", " : "").get_the_title($category_id);
			}

			$arr_cart_values = $this->get_cart_values($this->product_id);

			if($arr_cart_values['is_visible'] == true)
			{
				$product_time_limit = $this->get_product_time_limit($arr_cart_values['product_stock_max']);

				$product_has_variations = true;

				if($arr_cart_values['is_allowed_to_buy'] == true)
				{
					$arr_variations = $this->get_product_variations(['product_id' => $this->product_id, 'limit' => 1]);

					$product_has_variations = (count($arr_variations) > 0);
				}

				$json_output['product_response'][] = array(
					'product_id' => $this->product_id,
					'product_title' => esc_html($this->product_title),
					'product_clock' => ($this->product_clock),
					'product_address' => $this->product_address,
					'product_data' => $this->product_data,
					'product_category_id' => $product_category_id,
					'product_category' => $product_category,
					'product_location' => $this->product_location,
					'product_url' => $this->product_url,
					'product_price' => $this->product_price,
					'product_has_variations' => $product_has_variations,
					'is_allowed_to_buy' => $arr_cart_values['is_allowed_to_buy'],
					'is_allowed_to_buy_reason' => $arr_cart_values['is_allowed_to_buy_reason'],
					'product_in_cart' => $arr_cart_values['product_in_cart'],
					'product_time_limit' => $product_time_limit,
					'product_image' => $product_image,
					'product_meta' => $this->product_meta,
					'product_description' => apply_filters('the_content', $this->product_description),
					'product_has_email' => $this->product_has_email,
					'product_map' => $this->product_map,
					'product_timestamp' => current_time('mysql'),
				);
			}
		}
	}

	function api_webshop_call()
	{
		global $wpdb, $obj_base;

		$json_output = array(
			'success' => false,
		);

		$type = check_var('type');
		$type_switch = "";

		if(IS_SUPER_ADMIN)
		{
			$json_output['debug'] = $type;
		}

		if(substr($type, 0, 1) == "?")
		{
			if(IS_SUPER_ADMIN)
			{
				$json_output['debug'] .= " has_question_mark";
			}

			$arr_type = explode("&amp;", substr($type, 1));

			foreach($arr_type as $str_type)
			{
				list($key, $value) = explode("=", $str_type);

				if(IS_SUPER_ADMIN)
				{
					$json_output['debug'] .= " ".$key." = ".$value;
				}

				if($key == 'type')
				{
					$type_switch = $value;
				}

				else
				{
					$$key = $value; //$search_text etc.
				}
			}
		}

		else
		{
			if(IS_SUPER_ADMIN)
			{
				$json_output['debug'] .= " has_no_question_mark";
			}

			$arr_type = explode("/", $type);

			$type_switch = $arr_type[0];
		}

		//$arr_fields_excluded = array($this->meta_prefix.'searchable');

		switch($type_switch)
		{
			/*case 'admin':
				if(is_user_logged_in())
				{
					do_log(__FUNCTION__.":".__LINE__." - Is this even used?");

					if(isset($arr_type[3]) && in_array($arr_type[3], array('list', 'edit', 'save')))
					{
						$arr_type[2] = $arr_type[3];
					}

					$type_temp = $arr_type[1]."/".$arr_type[2];

					switch($type_temp)
					{
						case 'webshop/list':
							$arr_list = [];

							$query_where = "";

							if(1 == 1 || !IS_ADMINISTRATOR)
							{
								$query_where .= " AND post_author = '".get_current_user_id()."'";
							}

							$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_status, post_modified FROM ".$wpdb->posts." WHERE post_type = %s AND (post_status = %s OR post_status = %s)".$query_where, $this->post_type_products, 'publish', 'draft'));

							foreach($result as $r)
							{
								$arr_list[] = array(
									'post_id' => $r->ID,
									'post_title' => $r->post_title.($r->post_status == 'draft' ? " (".__("Draft").")" : ""),
									'post_url' => get_permalink($r->ID),
									'post_modified' => format_date($r->post_modified),
								);
							}

							$json_output['success'] = true;
							$json_output['admin_webshop_response'] = array(
								'type' => $arr_type[0]."_".str_replace("/", "_", $type_temp),
								'list' => $arr_list,
							);
						break;

						case 'webshop/edit':
							$post_id = (isset($arr_type[3]) ? $arr_type[3] : 0);

							$json_output['admin_webshop_response'] = array(
								'type' => $arr_type[0]."_".str_replace("/", "_", $type_temp),
								'post_id' => $post_id,
								'post_title' => "",
								'post_name' => "",
								'meta_boxes' => [],
								'timestamp' => current_time('mysql'),
							);

							if($post_id > 0)
							{
								$arr_meta_boxes = $this->rwmb_meta_boxes([]);

								$query_where = "";

								if(1 == 1 || !IS_ADMINISTRATOR)
								{
									$query_where .= " AND post_author = '".get_current_user_id()."'";
								}

								$result = $wpdb->get_results($wpdb->prepare("SELECT post_title, post_name, post_type, post_author FROM ".$wpdb->posts." WHERE post_type = %s AND (post_status = %s OR post_status = %s) AND ID = '%d'".$query_where, $this->post_type_products, 'publish', 'draft', $post_id));

								foreach($result as $r)
								{
									$json_output['admin_webshop_response']['post_title'] = $post_title = esc_attr($r->post_title);
									$json_output['admin_webshop_response']['post_name'] = $post_name = $r->post_name;
									$post_type = $r->post_type;
									$post_author = $r->post_author;

									foreach($arr_meta_boxes as $box_id => $arr_meta_box)
									{
										if(!isset($arr_meta_box['context']))
										{
											$arr_meta_boxes[$box_id]['context'] = 'normal';
										}

										if(in_array($post_type, $arr_meta_box['post_types']))
										{
											foreach($arr_meta_box['fields'] as $field_id => $arr_field)
											{
												$arr_meta_boxes[$box_id]['fields'][$field_id]['error'] = $arr_meta_boxes[$box_id]['fields'][$field_id]['class'] = "";
												$arr_children_temp = [];

												$id_temp = $arr_meta_box['fields'][$field_id]['id'];
												$value_temp = "";
												$type_temp = $arr_meta_boxes[$box_id]['fields'][$field_id]['type'];
												$multiple_temp = (isset($arr_meta_box['fields'][$field_id]['multiple']) ? $arr_meta_box['fields'][$field_id]['multiple'] : false);

												// Add options
												switch($type_temp)
												{
													case 'custom_categories':
														$post_name_temp = str_replace($this->meta_prefix, "", $id_temp);
														$post_id_temp = $wpdb->get_var($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_name = %s", $this->post_type_document_type, $post_name_temp));

														$arr_data = [];
														get_post_children(array(
															'add_choose_here' => true,
															'post_type' => $this->post_type_custom_categories,
															'join' => " INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = '".$this->meta_prefix."document_type'",
															'where' => "meta_value = '".esc_sql($post_id_temp)."'",
															//'debug' => true,
														), $arr_data);

														$arr_meta_boxes[$box_id]['fields'][$field_id]['options'] = $arr_data;
													break;

													case 'education':
														if(is_plugin_active("mf_education/index.php"))
														{
															$obj_education = new mf_education();

															$arr_data = [];
															get_post_children(array('add_choose_here' => false, 'post_type' => $obj_education->post_type), $arr_data);

															$arr_meta_boxes[$box_id]['fields'][$field_id]['options'] = $arr_data;

															$multiple_temp = true;
														}
													break;

													case 'event':
														if(!is_plugin_active("mf_calendar/index.php"))
														{
															$arr_meta_boxes[$box_id]['fields'][$field_id]['error'] = sprintf(__("You have to install the plugin %s first", 'lang_webshop'), "MF Calendar");
														}
													break;

													case 'location':
													case 'select3':
														$multiple_temp = true;
													break;

													case 'page':
														$arr_data = [];
														get_post_children(array('add_choose_here' => true), $arr_data);

														$arr_meta_boxes[$box_id]['fields'][$field_id]['options'] = $arr_data;
													break;

													case 'social':
														if(is_plugin_active("mf_social_feed/index.php"))
														{
															$obj_social_feed = new mf_social_feed();

															$arr_data = [];
															get_post_children(array('add_choose_here' => true, 'post_type' => $obj_social_feed->post_type), $arr_data);

															$arr_meta_boxes[$box_id]['fields'][$field_id]['options'] = $arr_data;

															$arr_meta_boxes[$box_id]['fields'][$field_id]['class'] .= " has_suffix";
															$arr_meta_boxes[$box_id]['fields'][$field_id]['suffix'] = "<a href='".admin_url("post-new.php?post_type=".$obj_social_feed->post_type)."'><i class='fa fa-plus-circle fa-lg'></i></a>";
														}

														else
														{
															$arr_meta_boxes[$box_id]['fields'][$field_id]['error'] = sprintf(__("You have to install the plugin %s first", 'lang_webshop'), "MF Social Feed");
														}
													break;
												}

												// Add multiple attributes
												switch($type_temp)
												{
													case 'custom_categories':
													case 'education':
													//case 'event':
													case 'location':
													case 'select':
													case 'select3':
													case 'select':
														if($multiple_temp)
														{
															$arr_meta_boxes[$box_id]['fields'][$field_id]['class'] = " form_select_multiple";
															$arr_meta_boxes[$box_id]['fields'][$field_id]['attributes']['class'] = "mf_form_field multiselect";
															$arr_meta_boxes[$box_id]['fields'][$field_id]['attributes']['multiple'] = "";
															$arr_meta_boxes[$box_id]['fields'][$field_id]['attributes']['size'] = get_select_size(array('count' => count($arr_meta_boxes[$box_id]['fields'][$field_id]['options'])));

															do_action('init_multiselect');
														}
													break;
												}

												// Get saved value
												switch($type_temp)
												{
													case 'file_advanced':
														$value_temp = [];

														$result_files = $wpdb->get_results($wpdb->prepare("SELECT meta_value FROM ".$wpdb->postmeta." WHERE post_id = '%d' AND meta_key = %s", $post_id, $id_temp));

														foreach($result_files as $r_file)
														{
															list($file_name, $file_url) = get_attachment_data_by_id($r_file->meta_value);

															$value_temp[] = $file_name."|".$file_url."|".$r_file->meta_value;
														}
													break;

													case 'custom_categories':
													case 'education':
													//case 'event':
													case 'location':
													case 'select':
													case 'select3':
														$value_temp = get_post_meta($post_id, $id_temp, ($multiple_temp != true));

														if(isset($value_temp[0]) && is_array($value_temp[0]))
														{
															$value_temp = $value_temp[0]; // MB saves as array(0 => array(0, 1)) but we want it to be array(0, 1) when we render it
														}
													break;

													default:
														$value_temp = get_post_meta($post_id, $id_temp, ($multiple_temp == true ? false : true));
													break;
												}

												// Get default value if empty
												if($value_temp == '' || $value_temp == 0)
												{
													switch($type_temp)
													{
														case 'email':
															$user_data = get_userdata($post_author);

															$value_temp = $user_data->user_email;
														break;

														case 'event':
															$this->create_product_event_connection($post_id);
														break;
													}
												}

												$arr_meta_boxes[$box_id]['fields'][$field_id]['value'] = $value_temp;
												$arr_meta_boxes[$box_id]['fields'][$field_id]['multiple'] = $multiple_temp;
												$arr_meta_boxes[$box_id]['fields'][$field_id]['children'] = $arr_children_temp;
											}
										}

										else
										{
											unset($arr_meta_boxes[$box_id]);
										}
									}

									$json_output['success'] = true;
									$json_output['admin_webshop_response']['meta_boxes'] = $arr_meta_boxes;
								}
							}

							else
							{
								$json_output['admin_webshop_response']['post_title'] = get_user_info();
							}

							$json_output['admin_webshop_response']['name_product'] = __("Product", 'lang_webshop');
						break;

						case 'webshop/save':
							$post_id = check_var('post_id', 'int');
							$post_title = check_var('post_title');

							$json_output['admin_webshop_response'] = array(
								'type' => $type,
								'post_id' => $post_id,
								//'debug' => var_export($_REQUEST, true),
							);

							if($post_id > 0)
							{
								$arr_meta_boxes = $this->rwmb_meta_boxes([]);

								$query_where = "";
								$query_where .= " AND post_author = '".get_current_user_id()."'";

								$result = $wpdb->get_results($wpdb->prepare("SELECT post_title, post_name, post_type FROM ".$wpdb->posts." WHERE post_type = %s AND (post_status = %s OR post_status = %s) AND ID = '%d'".$query_where, $this->post_type_products, 'publish', 'draft', $post_id));

								foreach($result as $r)
								{
									$post_title_old = esc_attr($r->post_title);
									$post_type = $r->post_type;

									$error = $reload = $updated = false;

									$post_data = array(
										'ID' => $post_id,
										'post_status' => 'publish',
										'post_modified' => current_time('mysql'),
										'meta_input' => [],
									);

									if($post_title != $post_title_old)
									{
										$post_data['post_title'] = $post_title;

										$updated = true;
									}

									foreach($arr_meta_boxes as $box_id => $arr_meta_box)
									{
										if(in_array($post_type, $arr_meta_box['post_types']))
										{
											foreach($arr_meta_box['fields'] as $field_id => $arr_field)
											{
												$id_temp = $arr_meta_box['fields'][$field_id]['id'];
												$type_temp = $arr_meta_boxes[$box_id]['fields'][$field_id]['type'];
												$multiple_temp = (isset($arr_meta_box['fields'][$field_id]['multiple']) ? $arr_meta_box['fields'][$field_id]['multiple'] : false);

												if(!in_array($id_temp, $arr_fields_excluded))
												{
													// Prepare multiple
													switch($type_temp)
													{
														case 'education':
														case 'location':
														case 'select3':
															$multiple_temp = true;
														break;
													}

													// Prepare or save values
													switch($type_temp)
													{
														case 'file_advanced':
															$post_value_new = check_var($id_temp, 'char');

															list($arr_files, $arr_ids) = get_attachment_to_send($post_value_new);

															#################################
															// Delete old connections
															$wpdb->query($wpdb->prepare("DELETE FROM ".$wpdb->postmeta." WHERE post_id = '%d' AND meta_key = %s AND meta_value NOT IN('".implode("','", $arr_ids)."')", $post_id, $id_temp));

															if($wpdb->num_rows > 0)
															{
																$updated = true;
															}

															// Insert new connections
															foreach($arr_ids as $file_id)
															{
																$wpdb->get_results($wpdb->prepare("SELECT meta_id FROM ".$wpdb->postmeta." WHERE post_id = '%d' AND meta_key = %s AND meta_value = '%d'", $post_id, $id_temp, $file_id));

																if($wpdb->num_rows == 0)
																{
																	$wpdb->query($wpdb->prepare("INSERT INTO ".$wpdb->postmeta." SET post_id = '%d', meta_key = %s, meta_value = '%d'", $post_id, $id_temp, $file_id));

																	if($wpdb->num_rows > 0)
																	{
																		$updated = true;
																	}
																}
															}
															#################################
														break;

														//case 'custom_categories':
														//case 'education':
														//case 'event':
														//case 'location':
														//case 'select':
														case 'select3':
															$post_value_new = check_var($id_temp, ($multiple_temp == true ? 'array' : 'char'));

															if($this->update_rwmb_post_meta($post_id, $id_temp, $post_value_new))
															{
																$updated = true;
															}
														break;

														default:
															$post_value_old = get_post_meta($post_id, $id_temp, ($multiple_temp == true ? false : true));
															$post_value_new = check_var($id_temp, ($multiple_temp == true ? 'array' : 'char'));

															if($post_value_new != $post_value_old)
															{
																$post_data['meta_input'][$id_temp] = $post_value_new;
																//do_log(sprintf("Changed from %s to %s for %s in %s", var_export($post_value_old, true), var_export($post_value_new, true), $id_temp, $post_title));

																$updated = true;
															}
														break;
													}
												}
											}
										}
									}

									if($error == true)
									{
										// Do nothing. $json_output['message'] should be set so the user knows what's gone wrong
									}

									else
									{
										if(wp_update_post($post_data) > 0 || $updated == true)
										{
											do_action('rwmb_after_save_post', $post_id);

											$json_output['success'] = true;
											$json_output['message'] = sprintf(__("I have saved the information for you. %sView the page here%s", 'lang_webshop'), "<a href='".get_permalink($post_id)."'>", "</a>");

											if($reload == true)
											{
												$json_output['next_request'] = "admin/webshop/edit/".$post_id;
											}
										}

										else
										{
											$json_output['message'] = __("I could not update the information for you", 'lang_webshop');
										}
									}

									else
									{
										//$json_output['message'] = __("It does not look like you changed anything, so nothing was saved", 'lang_webshop');
									}
								}
							}

							else
							{
								$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_title = %s AND post_author = '%d'", $this->post_type_products, 'publish', $post_title, get_current_user_id()));

								if($wpdb->num_rows == 0)
								{
									$post_data = array(
										'post_title' => $post_title,
										'post_type' => $this->post_type_products,
										'post_status' => 'publish',
									);

									$post_id = wp_insert_post($post_data);

									if($post_id > 0)
									{
										do_action('rwmb_after_save_post', $post_id);

										$json_output['success'] = true;
										$json_output['message'] = sprintf(__("I have saved the information for you. %sView the page here%s", 'lang_webshop'), "<a href='".get_permalink($post_id)."'>", "</a>");
										$json_output['next_request'] = "admin/webshop/edit/".$post_id;
										//$json_output['debug'] = "Created: ".$wpdb->last_query;
									}

									else
									{
										$json_output['message'] = __("I could not save the information for you", 'lang_webshop');
									}
								}

								else
								{
									$json_output['message'] = __("One with that title already exists", 'lang_webshop');
								}
							}
						break;
					}
				}

				else
				{
					$json_output['redirect'] = wp_login_url();
				}
			break;*/

			case 'add_to_cart':
				$json_output = $this->add_to_cart($json_output, $product_id);
			break;

			case 'webshop_cart':
				$json_output['success'] = true;
				$json_output = $this->get_webshop_cart($json_output);
			break;

			case 'amount':
			default:
				$order = check_var('order', 'char', true, get_option('setting_webshop_sort_default', 'menu_order'));

				$query_select = $query_join = $query_where = $query_group = $query_order = "";

				if(isset($search_text) && $search_text != '')
				{
					$query_where .= " AND (post_title LIKE '%".esc_sql($search_text)."%' OR post_content LIKE '%".esc_sql($search_text)."%')";
				}

				$query_join_filter = $query_where_filter = "";

				parse_str(ltrim($type, '?'), $type_params);

				$result_types = $this->get_document_types(array('select' => "ID, post_name", 'join' => "INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = '".$this->meta_prefix."document_searchable'", 'where_key' => "meta_value = %s", 'where_value' => 'yes', 'order' => "menu_order ASC"));

				foreach($result_types as $i => $r_type)
				{
					$type_post_name = $r_type->post_name;
					$type_custom = get_post_meta($r_type->ID, $this->meta_prefix.'document_type', true);

					if(in_array($type_custom, array('categories', 'categories_v2', 'custom_categories', 'location')))
					{
						$filter_value = (isset($type_params[$type_post_name]) ? $type_params[$type_post_name] : check_var($type_post_name, 'char'));

						if(is_string($filter_value) && $filter_value != '')
						{
							switch($type_custom)
							{
								case 'categories':
								case 'categories_v2':
									$filter_meta_key = $this->meta_prefix.'category';
								break;

								default:
									$filter_meta_key = $this->meta_prefix.$type_post_name;
								break;
							}

							$alias = "filter_".intval($i);

							$query_join_filter .= " INNER JOIN ".$wpdb->postmeta." AS ".$alias." ON ".$wpdb->posts.".ID = ".$alias.".post_id AND ".$alias.".meta_key = '".esc_sql($filter_meta_key)."'";
							$query_where_filter .= " AND ".$alias.".meta_value = '".esc_sql($filter_value)."'";
						}
					}
				}

				$query_join .= " LEFT JOIN ".$wpdb->postmeta." AS searchable ON ".$wpdb->posts.".ID = searchable.post_id AND searchable.meta_key = '".$obj_base->meta_prefix.'page_index'."'";
				$query_where .= " AND (searchable.meta_value IS NULL OR searchable.meta_value != 'no')";

				$query_join .= " LEFT JOIN ".$wpdb->postmeta." AS variations ON ".$wpdb->posts.".ID = variations.post_id AND variations.meta_key = '".$this->meta_prefix.'variation'."'";
				$query_where .= " AND variations.meta_value IS NULL";

				switch($order)
				{
					default:
					case 'alphabetical':
						$query_order .= ($query_order != '' ? ", " : "")."post_title ASC";
					break;

					case 'menu_order':
						$query_order .= ($query_order != '' ? ", " : "")."menu_order ASC";
					break;

					case 'newest':
					case 'latest':
						$query_order .= ($query_order != '' ? ", " : "")."post_date DESC";
					break;

					case 'random':
						$query_order .= ($query_order != '' ? ", " : "")."RAND()";
					break;

					case 'size':
						$size_post_name = $this->get_post_name_for_type('size');

						if($size_post_name != '')
						{
							$query_join .= " LEFT JOIN ".$wpdb->postmeta." AS meta_size ON ".$wpdb->posts.".ID = meta_size.post_id AND meta_size.meta_key = '".esc_sql($this->meta_prefix.$size_post_name)."'";
							$query_order .= ($query_order != '' ? ", " : "")."(meta_size.meta_value + 0) ASC";
						}
					break;
				}

				if(isset($filter))
				{
					switch($filter)
					{
						case 'products':
							$query_join .= " LEFT JOIN ".$wpdb->postmeta." AS pm_addons ON ".$wpdb->posts.".ID = pm_addons.post_id AND pm_addons.meta_key = '".$this->meta_prefix."parent_products'";
							$query_where .= " AND (post_parent = '0' AND (pm_addons.meta_value = '' OR pm_addons.meta_value IS null))";
							$query_group = $wpdb->posts.".ID";
						break;

						case 'addons':
							$query_join .= " LEFT JOIN ".$wpdb->postmeta." AS pm_addons ON ".$wpdb->posts.".ID = pm_addons.post_id";
							$query_where .= " AND (post_parent > '0' OR pm_addons.meta_key = '".$this->meta_prefix."parent_products' AND pm_addons.meta_value != '')";
							$query_group = $wpdb->posts.".ID";
						break;
					}

					/*$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_parent > '0' LIMIT 0, 1", $this->post_type_products, 'publish'));

					$shop_has_addon = ($wpdb->num_rows > 0);

					if($shop_has_addon == false)
					{
						$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s WHERE post_type = %s AND post_status = %s AND post_password = '' AND meta_value != '' LIMIT 0, 1", $this->meta_prefix.'parent_products', $this->post_type_products, 'publish'));

						$shop_has_addon = ($wpdb->num_rows > 0);
					}*/
				}

				$json_output['product_response'] = [];

				if($query_group != '')
				{
					$query_group = " GROUP BY ".$query_group;
				}

				if($query_order != '')
				{
					$query_order = " ORDER BY ".$query_order;
				}

				$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_excerpt, post_content".$query_select." FROM ".$wpdb->posts.$query_join.$query_join_filter." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_parent = '%d'".$query_where.$query_where_filter.$query_group.$query_order, $this->post_type_products, 'publish', 0));

				if(IS_SUPER_ADMIN)
				{
					$json_output['debug'] .= ", ".$wpdb->last_query;
					//do_log($wpdb->last_query);
				}

				foreach($result as $r)
				{
					$this->get_product_data(array('product' => $r, 'single_image' => true, 'show_location_in_data' => false), $json_output);

					$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_excerpt, post_content".$query_select." FROM ".$wpdb->posts.$query_join." WHERE post_type = %s AND post_status = %s AND post_password = '' AND post_parent = '%d'".$query_where.$query_group.$query_order, $this->post_type_products, 'publish', $r->ID));

					if(IS_SUPER_ADMIN)
					{
						$json_output['debug'] .= ", ".$wpdb->last_query;
					}

					foreach($result as $r)
					{
						$this->get_product_data(array('product' => $r, 'single_image' => true, 'show_location_in_data' => false), $json_output);
					}
				}

				$json_output['success'] = true;

				if($type == 'amount')
				{
					$json_output['product_amount'] = count($json_output['product_response']);

					unset($json_output['product_response']);
				}
			break;
		}

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function get_user_info($type)
	{
		$out = "";

		switch($type)
		{
			case 'address':
				if(is_user_logged_in())
				{
					$out = get_the_author_meta('profile_address_street', get_current_user_id());
				}
			break;

			case 'city':
				if(is_user_logged_in())
				{
					$out = get_the_author_meta('profile_address_city', get_current_user_id());
				}
			break;

			case 'country':
				if(is_user_logged_in())
				{
					$out = get_the_author_meta('profile_country', get_current_user_id());

					if($out > 0 && is_plugin_active("mf_address/index.php"))
					{
						global $obj_address;

						$out = $obj_address->get_countries_for_select()[$out];
					}
				}
			break;

			case 'email':
				if(is_user_logged_in())
				{
					$user_data = get_userdata(get_current_user_id());

					$out = $user_data->user_email;
				}
			break;

			/*case 'name':
				if(is_user_logged_in())
				{
					$user_data = get_userdata(get_current_user_id());

					$out = $user_data->display_name;
				}
			break;*/

			case 'first_name':
				if(is_user_logged_in())
				{
					$user_data = get_userdata(get_current_user_id());

					$out = $user_data->first_name;
				}
			break;

			case 'last_name':
				if(is_user_logged_in())
				{
					$user_data = get_userdata(get_current_user_id());

					$out = $user_data->last_name;
				}
			break;

			//case 'tel':
			case 'telno':
				if(is_user_logged_in())
				{
					$out = get_the_author_meta('profile_phone', get_current_user_id());
				}
			break;

			case 'zip':
				if(is_user_logged_in())
				{
					$out = get_the_author_meta('profile_address_zipcode', get_current_user_id());
				}
			break;
		}

		return $out;
	}

	function api_webshop_fetch_info()
	{
		global $wpdb;

		$json_output = array(
			'success' => false,
		);

		$this->order_cart_hash = $this->get_cookie();

		$arr_fields = check_var('arr_fields');

		$out = [];

		$obj_encryption = new mf_encryption(__CLASS__);

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_parent FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

		foreach($result as $r)
		{
			$order_id = $r->ID;
			$order_parent = $r->post_parent;

			if($order_parent > 0)
			{
				foreach($this->arr_meta_keys as $meta_key)
				{
					$order_detail = get_post_meta($order_parent, $this->meta_prefix.$meta_key, true);

					if($order_detail != '')
					{
						$out[] = array('id' => $meta_key, 'value' => $obj_encryption->decrypt($order_detail, md5($this->order_cart_hash)));
					}
				}
			}

			foreach($this->arr_meta_keys as $meta_key)
			{
				$order_detail = get_post_meta($order_id, $this->meta_prefix.$meta_key, true);

				if($order_detail != '')
				{
					$out[] = array('id' => $meta_key, 'value' => $obj_encryption->decrypt($order_detail, md5($this->order_cart_hash)));
				}
			}
		}

		if(count($out) == 0)
		{
			foreach($arr_fields as $key => $arr_value)
			{
				$value_temp = "";

				if(isset($arr_value[1]))
				{
					$value_temp = $this->get_user_info($arr_value[1]);

					if($value_temp == '')
					{
						$value_temp = apply_filters('filter_visitor_'.$arr_value[1], '');
					}
				}

				if($value_temp != '')
				{
					$out[] = array('id' => $arr_value[0], 'value' => $value_temp);
				}
			}
		}

		$json_output['success'] = true;
		$json_output['response_fields'] = $out;

		header("Content-Type: application/json");
		echo json_encode($json_output);
		die();
	}

	function api_webshop_order_update()
	{
		global $wpdb;

		$json_output = array(
			'success' => false,
		);

		$this->order_cart_hash = $this->get_cookie();

		foreach($this->arr_meta_keys as $meta_key)
		{
			$this->order_details[$meta_key] = check_var($meta_key);
		}

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_parent FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

		if($wpdb->num_rows > 0)
		{
			$obj_encryption = new mf_encryption(__CLASS__);

			foreach($result as $r)
			{
				$order_id = $r->ID;
				$order_parent = $r->post_parent;

				$post_data = array('meta_input' => array());

				foreach($this->arr_meta_keys as $meta_key)
				{
					if($this->order_details[$meta_key] != '')
					{
						$this->order_details[$meta_key] = $obj_encryption->encrypt($this->order_details[$meta_key], md5($this->order_cart_hash));
					}

					$post_data['meta_input'][$this->meta_prefix.$meta_key] = $this->order_details[$meta_key];
				}

				// More Information
				########################
				if($order_parent > 0)
				{
					$arr_products = get_post_meta_or_default($order_parent, $this->meta_prefix.'products', true, []);
				}

				else
				{
					$arr_products = get_post_meta_or_default($order_id, $this->meta_prefix.'products', true, []);
				}

				foreach($arr_products as $key => $arr_product)
				{
					$arr_product_checkout_information = get_post_meta($arr_product['id'], $this->meta_prefix.'product_checkout_information', false);

					if(is_array($arr_product_checkout_information) && count($arr_product_checkout_information) > 0)
					{
						$arr_checkout_information = $this->get_checkout_information();

						for($i = 0; $i < $arr_product['amount']; $i++)
						{
							foreach($arr_product_checkout_information as $checkout_name)
							{
								//do_log(__FUNCTION__." - ".$checkout_name.": ".var_export($_REQUEST[$checkout_name.'_'.$arr_product['id'].'_'.$i])." -> ".check_var($checkout_name.'_'.$arr_product['id'].'_'.$i, 'array'));

								if($arr_checkout_information[$checkout_name]['type'] == 'select_multiple')
								{
									$post_data['meta_input'][$this->meta_prefix.'checkout_name_'.$checkout_name.'_'.$arr_product['id'].'_'.$i] = check_var($checkout_name.'_'.$arr_product['id'].'_'.$i, 'array');
								}

								else
								{
									$post_data['meta_input'][$this->meta_prefix.'checkout_name_'.$checkout_name.'_'.$arr_product['id'].'_'.$i] = check_var($checkout_name.'_'.$arr_product['id'].'_'.$i);
								}
							}
						}
					}
				}
				########################

				$post_data['ID'] = $order_id;
				$post_data['meta_input'] = apply_filters('filter_meta_input', $post_data['meta_input'], $post_data['ID']);

				if(wp_update_post($post_data))
				{
					$json_output['success'] = true;
					$json_output['response_fields'] = [];

					/* Since the data is encrypted we can't do this. Then it has to loop through every order and decrypt the data, and then compare */
					/*if($this->order_details['address_street'] != '')
					{
						$result_address = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status != %s AND ID != '%d' ORDER BY post_modified ASC", $this->meta_prefix.'address_street', $this->order_details['address_street'], $this->post_type_orders, 'trash', $order_id));

						foreach($result_address as $r)
						{
							$cart_hash = get_post_meta($r->ID, $this->meta_prefix.'cart_hash', true);

							$order_address_zip = get_post_meta($r->ID, $this->meta_prefix.'address_zip', true);

							if($order_address_zip != '')
							{
								$json_output['response_fields']['address_zip'] = $obj_encryption->decrypt($order_address_zip, md5($cart_hash));
							}
						}
					}*/
				}

				else
				{
					$json_output['error'] = "Not updated";
				}
			}
		}

		else
		{
			$json_output['error'] = "No order found (".$wpdb->last_query.")";
		}

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function api_webshop_get_order_cart_hash()
	{
		global $wpdb;

		$json_output = array(
			'success' => false,
		);

		$this->order_cart_hash = $this->get_cookie();

		if($this->order_cart_hash != '')
		{
			$json_output['success'] = true;
			$json_output['order_cart_hash'] = $this->order_cart_hash;
		}

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function api_webshop_update_product_amount()
	{
		global $wpdb, $obj_base;

		$json_output = array(
			'success' => false,
		);

		$this->order_cart_hash = $this->get_cookie();

		$product_name = check_var('product_name');
		$product_amount = check_var('product_amount', 'int');

		list($product_rest, $product_id) = explode("_", $product_name);

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

		if($wpdb->num_rows > 0)
		{
			foreach($result as $r)
			{
				$arr_products = get_post_meta_or_default($r->ID, $this->meta_prefix.'products', true, []);

				foreach($arr_products as $key => $arr_product)
				{
					if(isset($arr_product['id']) && $arr_product['id'] == $product_id)
					{
						if($product_amount > 0)
						{
							$arr_cart_values = $this->get_cart_values($product_id);

							if($arr_cart_values['is_allowed_to_buy'] || $product_amount < $arr_products[$key]['amount'])
							{
								$arr_products[$key]['amount'] = $product_amount;
							}
						}

						else
						{
							unset($arr_products[$key]);
						}

						break;
					}
				}

				$arr_products = array_values($arr_products);

				$post_data = array(
					'ID' => $r->ID,
					'meta_input' => apply_filters('filter_meta_input', array(
						$this->meta_prefix.'products' => $arr_products,
					)),
				);

				if(wp_update_post($post_data) > 0)
				{
					$json_output['success'] = true;
					$json_output = $this->get_webshop_cart($json_output);
				}

				else
				{
					$json_output['error'] = "I could not update (".$wpdb->last_query.")";
				}
			}
		}

		else
		{
			$json_output['error'] = "No order found (".$wpdb->last_query.")";
		}

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function api_webshop_buy_button()
	{
		global $wpdb;

		$json_output = array(
			'success' => false,
		);

		$this->order_cart_hash = $this->get_cookie(false);

		if($this->order_cart_hash != '')
		{
			$product_id = check_var('product_id');

			$arr_products = $this->get_order_products();

			foreach($arr_products as $key => $arr_product)
			{
				if(isset($arr_product['id']) && $arr_product['id'] == $product_id)
				{
					$json_output['success'] = true;
					$json_output['product_amount'] = $arr_product['amount'];
				}
			}
		}

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function api_webshop_add_to_cart()
	{
		$json_output = array(
			'success' => false,
		);

		$product_id = check_var('product_id');
		$arr_variations = $this->get_posted_variations($product_id);

		$json_output = $this->add_to_cart($json_output, $product_id, $arr_variations);

		nocache_headers();
		header('Content-Type: application/json');
		echo json_encode($json_output);
		die();
	}

	function get_posted_variations($product_id)
	{
		$arr_out = [];

		if(isset($_POST['variations']) && $_POST['variations'] != '')
		{
			$arr_raw = [];
			parse_str(wp_unslash($_POST['variations']), $arr_raw);

			foreach($arr_raw as $key => $value)
			{
				if(strpos($key, 'variation_') === 0 && $value != '')
				{
					$variation_id = (int)substr($key, strlen('variation_'));

					if($variation_id > 0)
					{
						$arr_out[$variation_id] = sanitize_text_field($value);
					}
				}
			}

			ksort($arr_out); // Same selection must always produce the same array
		}

		return $arr_out;
	}

	function process_stripe_payment(WP_REST_Request $request)
	{
		global $wpdb;

		$setting_webshop_payment_alternatives = get_option_or_default('setting_webshop_payment_alternatives', []);

		$arr_json = json_decode($request->get_body(), true);

		$this->order_cart_hash = sanitize_text_field($arr_json['order_id']);
		$test_mode = sanitize_text_field($arr_json['test_mode']);
		$payment_intent_id = (isset($arr_json['payment_intent_id']) ? sanitize_text_field($arr_json['payment_intent_id']) : null);
		$payment_method_id = (isset($arr_json['payment_method_id']) ? sanitize_text_field($arr_json['payment_method_id']) : null);

		if($test_mode != 'no' && in_array('stripe_test', $setting_webshop_payment_alternatives))
		{
			$setting_key = 'setting_webshop_stripe_secret_key_test';
			$payment_method = 'stripe_test';
		}

		else
		{
			$setting_key = 'setting_webshop_stripe_secret_key';
			$payment_method = 'stripe';
		}

		$secret_key = get_option($setting_key);
		$setting_webshop_currency = get_option('setting_webshop_currency');

		$obj_encryption = new mf_encryption(__CLASS__);
		$secret_key = $obj_encryption->decrypt($secret_key, md5(AUTH_KEY));

		$arr_cart_data = $this->get_webshop_cart([], $this->order_cart_hash);

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = %s AND meta_value = %s WHERE post_type = %s AND post_status = %s AND post_password = '' ORDER BY post_modified DESC LIMIT 0, 1", $this->meta_prefix.'cart_hash', $this->order_cart_hash, $this->post_type_orders, 'draft'));

		if($wpdb->num_rows == 0)
		{
			return new WP_REST_Response(['error' => __("I am sorry but I could not find an order to process", 'lang_webshop')], 400);
		}

		foreach($result as $r)
		{
			$order_id = $r->ID;
			$return_url = esc_url(get_permalink($order_id));

			$ch = curl_init();

			if($payment_intent_id)
			{
				// Stage 2: payment was already confirmed client-side via confirmCardPayment
				curl_setopt($ch, CURLOPT_URL, 'https://api.stripe.com/v1/payment_intents/'.$payment_intent_id);
				curl_setopt($ch, CURLOPT_HTTPGET, true);
			}

			else
			{
				// Stage 1: creating + attempting a new PaymentIntent
				curl_setopt($ch, CURLOPT_URL, 'https://api.stripe.com/v1/payment_intents');
				curl_setopt($ch, CURLOPT_POST, true);
				curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
					'amount' => (int)round($arr_cart_data['response_webshop_cart']['total_sum_stripe_raw'] * 100),
					'currency' => $setting_webshop_currency,
					'payment_method' => $payment_method_id,
					'confirmation_method' => 'automatic',
					'confirm' => 'true',
					'return_url' => $return_url,
					'metadata' => ['order_id' => $order_id],
				]));
			}

			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer '.$secret_key]);

			$content = curl_exec($ch);
			$arr_json = json_decode($content, true);

			switch($arr_json['status'])
			{
				case 'succeeded':
					$expected_amount = (int)round($arr_cart_data['response_webshop_cart']['total_sum_stripe_raw'] * 100);

					if((int)$arr_json['amount'] !== $expected_amount || strtolower($arr_json['currency']) !== strtolower($setting_webshop_currency) || (int)($arr_json['metadata']['order_id'] ?? '') !== (int)$order_id)
					{
						do_log(__FUNCTION__." - Payment mismatch for order ".$order_id.": ".var_export($arr_json, true));

						return new WP_REST_Response(['error' => __("I am sorry but the payment could not be verified. An administrator has been notified about this.", 'lang_webshop')], 400);
					}

					else
					{
						$return_url = $this->save_payment_success(array(
							'post_id' => $order_id,
							'payment_method' => $payment_method,
							'payment_method_id' => $arr_json['payment_method'],
							'test_mode' => $test_mode,
							'order_status' => 'paid',
							'arr_cart_data' => $arr_cart_data,
							'setting_webshop_currency' => $setting_webshop_currency,
						));

						return [
							'success' => true,
							'return_url' => $return_url,
						];
					}
				break;

				case 'requires_action':
					return new WP_REST_Response([
						'requires_action' => true,
						'payment_intent_client_secret' => $arr_json['client_secret'],
						'order_id' => $order_id,
					], 200);
				break;

				default:
					if(isset($arr_json['error']))
					{
						return new WP_REST_Response(['error' => $arr_json['error']['message']], 400);
					}

					else
					{
						do_log(__FUNCTION__." - Unknown response: ".var_export($arr_json, true));

						return new WP_REST_Response(['error' => __("I am sorry but the payment failed. An administrator has been notified about this.", 'lang_webshop')], 400);
					}
				break;
			}
		}
	}

	function filter_rest_authentication_errors($out)
	{
		if(strpos($_SERVER['REQUEST_URI'], '/wp-json/'.__CLASS__.'/process_stripe_payment') !== false)
		{
			$out = true;
		}

		return $out;
	}

	function rest_api_init()
	{
		register_rest_route(__CLASS__, '/process_stripe_payment', [
			'methods' => 'POST',
			'callback' => array($this, 'process_stripe_payment'),
			'permission_callback' => '__return_true',
		]);
	}

	function get_spinner_template($data)
	{
		return "<".$data['tag'].">"
			.apply_filters('get_loading_animation', '', ['class' => $data['size']])
		."</".$data['tag'].">";
	}

	function get_templates($data)
	{
		global $wpdb, $obj_base;

		if(!isset($obj_base))
		{
			$obj_base = new mf_base();
		}

		if(!isset($data['button_text'])){		$data['button_text'] = '';}

		$out = $obj_base->get_templates(array('lost_connection'));

		if(!isset($this->template_used[$data['type']]) || $this->template_used[$data['type']] == false)
		{
			switch($data['type'])
			{
				case 'products':
					$out .= "<script type='text/template' id='template_product_message'>
						<li>
							<div class='grid_content'>".__("I could not find anything that corresponded to your choices", 'lang_webshop')."</div>
						</li>
					</script>

					<script type='text/template' id='template_product_item'>
						<li id='product_<%- product_id %>'<%= (product_url != '#' ? '' : ' class=ghost') %>>
							<a href='<%- product_url %>'>
								<div class='grid_image'".(IS_ADMINISTRATOR ? " rel='".__FUNCTION__."'" : "").">
									<%= product_image %>
									<% if(product_category != '' || product_data != '')
									{ %>
										<div class='grid_meta'>";

											if(1 == 1)
											{
												$out .= "<% if(product_category != ''){ %><span class='category' data-category='<%- product_category_id %>'><%= product_category %></span><% } %>";
											}

											else
											{
												$out .= "<% if(product_category != ''){ %><span class='category'><%= product_category %></span><% } %>";
											}

											$out .= "<% if(product_data != ''){ %><%= product_data %><% } %>
										</div>
									<% } %>
								</div>
							</a>
							<div class='grid_content'>
								<a href='<%- product_url %>' class='grid_title'><%= product_title %></a>
								<% if(product_location != '')
								{ %>
									<p class='product_location'><%= product_location %></p>
								<% } %>
								<% if(product_clock != '')
								{ %>
									<span class='product_clock'><%= product_clock %></span>
								<% } %>
								<% if(product_description != '')
								{ %>
									<div class='grid_text'>
										<%= product_description %>
									</div>
								<% } %>
								<% if(product_meta.length > 0)
								{ %>
									<ul class='product_meta'>
										<% _.each(product_meta, function(meta)
										{ %>
											<li class='<%= meta.class %>'><%= meta.content %></li>
										<% }); %>
									</ul>
								<% } %>
							</div>
							<div class='grid_buttons is-layout-flex wp-block-buttons-is-layout-flex'>
								<% if(product_price != '')
								{ %>";

									$post_id_cart = apply_filters('get_block_search', 0, 'mf/webshopcart');

									if($post_id_cart > 0)
									{
										$out .= "<div class='wp-block-button cart_buttons'>
											<% if(is_allowed_to_buy)
											{ %>
												<% if(product_has_variations)
												{ %>
													<a href='<%- product_url %>' class='wp-block-button__link' title='".__("Choose options and add this to your cart", 'lang_webshop')."'><i class='fa fa-plus'></i></a>
												<% }

												else
												{ %>
													<a href='#' class='wp-block-button__link add_to_cart' title='".__("Add this to your cart", 'lang_webshop')."'><i class='fa fa-plus'></i></a>
												<% } %>
											<% }

											else
											{ %>
												<a href='#' class='wp-block-button__link disabled' title='<%- is_allowed_to_buy_reason %>'><i class='fa fa-plus'></i></a>
											<% } %>

											<a href='".get_the_permalink($post_id_cart)."' class='wp-block-button__link in_cart<% if(!(product_in_cart > 0)){ %> hide<% } %>' rel='nofollow' title='".__("Go to your cart", 'lang_webshop')."'><span><%= product_in_cart %></span><i class='fa fa-check'></i></a>
											<% if(product_time_limit > 0)
											{ %>
												<a href='#' class='wp-block-button__link has_time_limit<% if(!(product_in_cart > 0)){ %> hide<% } %>' title='".sprintf(__("This is a product with a timelimit. It will be removed from your cart in %s minutes if you do not update your cart, update your information or go to checkout.", 'lang_webshop'), "<%= product_time_limit %>")."'>
													<i class='fa fa-clock<% if(product_time_limit <= ".floor($this->product_time_limit / 2)."){ %> red<% } %>'></i>
												</a>
											<% } %>
										</div>";
									}

									else if(IS_SUPER_ADMIN)
									{
										$out .= "<div class='wp-block-button cart_buttons'>
											<a href='#' class='wp-block-button__link' title='".__("You need to create a page for the Cart", 'lang_webshop')."'><i class='fa fa-plus'></i></a>
										</div>"; //<span>".__("Add", 'lang_webshop')."</span>
									}

								$out .= "<% } %>";

								$wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_name = %s LIMIT 0, 1", 'wp_template', 'single-'.$this->post_type_products));

								if($wpdb->num_rows > 0)
								{
									$out .= "<div class='wp-block-button is-style-outline read_more_button'>
										<a href='<%- product_url %>' class='wp-block-button__link' aria-label='".sprintf(__("Read more about %s", 'lang_webshop'), "<%= product_title %>")."'>".__("Read More", 'lang_webshop')."</a>
									</div>";
								}

							$out .= "</div>
						</li>
					</script>";
				break;

				case 'webshop_cart':
					$post_id_search = apply_filters('get_block_search', 0, 'mf/webshopsearch');

					$setting_webshop_tax_display = get_option('setting_webshop_tax_display');

					$out .= "<script type='text/template' id='template_webshop_cart_empty'>
						<td colspan='".($setting_webshop_tax_display == 'yes' ? 6 : 5)."'>";

							if($post_id_search > 0)
							{
								$out .= "<p>".__("You don't have any products in your cart yet.", 'lang_webshop')."</p>
								<div class='wp-block-button'>
									<a href='".get_the_permalink($post_id_search)."' class='wp-block-button__link'>".__("Start shopping", 'lang_webshop')."</a>
								</div>";
							}

							else
							{
								$out .= sprintf(__("You don't have any products in your cart yet", 'lang_webshop'));
							}

						$out .= "</td>
					</script>

					<script type='text/template' id='template_webshop_cart_item'>
						<tr id='product_<%- id %>'>
							<td>
								<a href='<%- product_url %>'><%= product_title %></a>
								<% if(product_variations != '')
								{ %>
									<small><%= product_variations %></small>
								<% } %>
							</td>
							<td><%= price %></td>";

							if($setting_webshop_tax_display == 'yes')
							{
								$out .= "<td><%= product_tax %></td>";
							}

							$out .= "<td>
								<% if(is_editable == true)
								{ %>
									<input type='number' name='product_amount_<%- id %>' value='<%- amount %>' class='mf_form_field' inputmode='numeric' step='any' min='0' max='<%- product_amount_max %>'>
									<% if(product_time_limit > 0)
									{ %>
										<i class='fa fa-clock<% if(product_time_limit <= ".floor($this->product_time_limit / 2)."){ %> red<% } %>' title='".sprintf(__("This is a product with a timelimit. It will be removed from your cart in %s minutes if you do not update your cart, update your information or go to checkout.", 'lang_webshop'), "<%- product_time_limit %>")."'></i>
									<% } %>
								<% }

								else
								{ %>
									<span><%= amount %></span>
								<% } %>
							</td>
							<td><%= product_total %></td>
							<td>
								<% if(is_editable == true)
								{ %>
									<i class='fa fa-trash red'></i>
								<% }

								else
								{ %>
									<i class='fa fa-check green' title='".__("You have already paid for this", 'lang_webshop')."'></i>
								<% } %>
							</td>
						</tr>
					</script>

					<script type='text/template' id='template_webshop_checkout_information'>
						<% if(checkout_type == 'select' || checkout_type == 'select_multiple')
						{ %>
							<div class='form_<%= checkout_type %>'>
								<label for='<%- checkout_name %>_<%- product_id %>_<%- product_number %>'><%= checkout_label %></label>
								<select id='<%- checkout_name %>_<%- product_id %>_<%- product_number %>' name='<%- checkout_name %>_<%- product_id %>_<%- product_number %><% if(checkout_type == 'select_multiple'){ %>[]<% } %>' class='mf_form_field'<% if(checkout_type == 'select_multiple'){ %> multiple size='<%- (checkout_data.length || _.size(checkout_data)) %>'<% } else { %><%- checkout_xtra %><% } %>>
									<% _.each(checkout_data, function(meta_option_value, meta_option_key)
									{
										var keyStr = String(meta_option_key);
										var selected = false;

										if(Array.isArray(checkout_value))
										{
											selected = _.some(checkout_value, function(v){ return String(v) === keyStr; });
										}

										else
										{
											selected = (String(checkout_value) === keyStr);
										} %>
										<option value='<%- meta_option_key %>' <% if (selected) { %>selected<% } %>><%= meta_option_value %>
									<% }); %>
								</select>
							</div>
						<% }

						else if(checkout_type == 'checkbox_multiple')
						{ %>
							<div class='form_checkbox_multiple'>
								<label><%= checkout_label %></label>
								<ul>
									<% _.each(checkout_data, function(meta_option_value, meta_option_key)
									{
										var keyStr = String(meta_option_key);
										var selected = false;
										if(Array.isArray(checkout_value))
										{
											selected = _.some(checkout_value, function(v){ return String(v) === keyStr; });
										}
										else
										{
											selected = (String(checkout_value) === keyStr);
										} %>
										<li class='form_checkbox'>
											<input 
												type='checkbox'
												id='<%- checkout_name %>_<%- product_id %>_<%- product_number %>_<%- meta_option_key %>'
												name='<%- checkout_name %>_<%- product_id %>_<%- product_number %>[]'
												value='<%- meta_option_key %>'
												<% if (selected) { %>checked<% } %>
											>
											<label for='<%- checkout_name %>_<%- product_id %>_<%- product_number %>_<%- meta_option_key %>'>
												<%= meta_option_value %>
											</label>
										</li>
									<% }); %>
								</ul>
							</div>
						<% }

						else
						{ %>
							<div class='form_textfield'>
								<label for='<%- checkout_name %>_<%- product_id %>_<%- product_number %>'><%= checkout_label %></label>
								<input type='<%- checkout_type %>' name='<%- checkout_name %>_<%- product_id %>_<%- product_number %>' value='<%- checkout_value %>' class='mf_form_field'<%= checkout_xtra %>>
							</div>
						<% } %>
					</script>";

					/*switch($data['type'])
					{
						case 'email':
							$data['xtra'] .= " inputmode='".$data['type']."'";
						break;

						case 'int':
						case 'number':
							$data['type'] = 'text'; // It has to be text. If we change this to 'number' the script will erase all content when the user types a non-digit
							$data['xtra'] .= " inputmode='numeric'";
							$data['xtra'] .= " step='any'";
						break;

						case 'tel':
						case 'telno':
							$data['type'] = 'tel';
							$data['xtra'] .= " inputmode='numeric'";
						break;

						case 'url':
							$data['xtra'] .= " inputmode='".$data['type']."'";
						break;
					}

					if($data['required'])
					{
						do_action('load_script_required');

						$out .= " required";
					}*/
				break;
			}

			$this->template_used[$data['type']] = true;
		}

		return $out;
	}

	function get_transient_coordinates_from_ip()
	{
		$out = "";

		$type = 'geoplugin';
		//$type = 'ipapi';

		switch($type)
		{
			case 'ipgeolocationapi':
				$url = "https://api.ipgeolocationapi.com/geolocate/".$this->ip_temp;
			break;

			case 'geoplugin':
				$url = "http://www.geoplugin.net/json.gp?ip=".$this->ip_temp;
			break;

			case 'ipapi':
				$url = "http://ip-api.com/json/".$this->ip_temp;
			break;
		}

		list($content, $headers) = get_url_content(array(
			'url' => $url,
			'catch_head' => true,
		));

		$log_message = "I could not connect to IP Geo API";

		switch($headers['http_code'])
		{
			case 200:
				$arr_json = json_decode($content);

				switch($type)
				{
					case 'ipgeolocationapi':
						if(isset($arr_json->geo->latitude) && isset($arr_json->geo->longitude))
						{
							$out = $arr_json->geo->latitude.",".$arr_json->geo->longitude;
						}
					break;

					case 'geoplugin':
						if(isset($arr_json->geoplugin_latitude) && isset($arr_json->geoplugin_longitude))
						{
							$out = $arr_json->geoplugin_latitude.",".$arr_json->geoplugin_longitude;
						}
					break;

					case 'ipapi':
						if(isset($arr_json->lat) && isset($arr_json->lon))
						{
							$out = $arr_json->lat.",".$arr_json->lon;
						}
					break;
				}

				do_log($log_message, 'trash');
			break;

			default:
				do_log($log_message." (Type: ".$type."): ".$headers['http_code']." (".var_export($headers, true).", ".$content.")");
			break;
		}

		return $out;
	}

	function get_type_occurrence($data)
	{
		global $wpdb;

		return $wpdb->get_var($wpdb->prepare("SELECT COUNT(meta_key) FROM ".$wpdb->postmeta." WHERE meta_key = %s AND meta_value = %s", $data['key'], $data['value']));
	}

	function get_document_types($data)
	{
		global $wpdb;

		if(!isset($data['select'])){		$data['select'] = "ID";}
		if(!isset($data['join'])){			$data['join'] = "";}
		if(!isset($data['where_key'])){		$data['where_key'] = "";}
		if(!isset($data['where_value'])){	$data['where_value'] = "";}
		if(!isset($data['limit'])){			$data['limit'] = "";}
		if(!isset($data['order'])){			$data['order'] = "";}

		$query_where = "post_type = '".$this->post_type_document_type."' AND post_status = 'publish'";
		$query_join = $query_order = $query_limit = "";

		if($data['join'] != '')
		{
			$query_join = " ".$data['join'];
		}

		if($data['where_key'] != '' && $data['where_value'] != '')
		{
			$query_where .= ($query_where != '' ? " AND " : "").$data['where_key'];
			$query_args = $data['where_value'];
		}

		if($data['limit'] != '')
		{
			$query_limit = " LIMIT ".$data['limit'];
		}

		if($data['order'] != '')
		{
			$query_order = " ORDER BY ".$data['order'];
		}

		$query = "SELECT ".$data['select']." FROM ".$wpdb->posts.$query_join." WHERE ".$query_where.$query_order.$query_limit;

		if(isset($query_args))
		{
			$query = $wpdb->prepare($query, $query_args);
		}

		if($data['limit'] != '')
		{
			return $wpdb->get_var($query);
		}

		else
		{
			return $wpdb->get_results($query);
		}
	}

	function get_products_from_location($id)
	{
		global $wpdb;

		$location_post_name = $this->get_post_name_for_type('location');

		if($location_post_name != '')
		{
			$result = $wpdb->get_results($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE post_status = %s AND post_password = '' AND meta_key = %s AND meta_value = '%d' GROUP BY ID", 'publish', $this->meta_prefix.$location_post_name, $id));
		}

		else
		{
			$result = [];
		}

		return $result;
	}

	function get_post_type_info($data)
	{
		global $wpdb;

		if(!isset($data['select'])){	$data['select'] = "ID, post_name, post_title";}
		if(!isset($data['single'])){	$data['single'] = true;}

		$limit = $data['single'] == true ? " LIMIT 0, 1" : "";

		$query = $wpdb->prepare("SELECT ".$data['select']." FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE post_type = %s AND meta_key = %s AND meta_value = %s GROUP BY ID".$limit, $this->post_type_document_type, $this->meta_prefix.'document_type', $data['type']);

		$result = $wpdb->get_results($query);

		if($data['single'] == true)
		{
			foreach($result as $r)
			{
				return $r;
			}
		}

		else
		{
			return $result;
		}
	}

	function get_product_name($data)
	{
		global $wpdb;

		$out = "";

		if(isset($data['id']))
		{
			$out .= $wpdb->get_var($wpdb->prepare("SELECT post_title FROM ".$wpdb->posts." WHERE ID = %s", $data['id']));
		}

		else if(isset($data['email']))
		{
			$email_post_type = $this->get_post_name_for_type('email');

			$out .= $wpdb->get_var($wpdb->prepare("SELECT post_title FROM ".$wpdb->posts." INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id WHERE meta_key = '".$this->meta_prefix.$email_post_type."' AND meta_value = %s GROUP BY ID LIMIT 0, 1", $data['email']));
		}

		return $out;
	}

	function gather_product_meta($data)
	{
		global $wpdb, $obj_font_icons;

		if($data['public'] == 'yes' && (is_array($data['meta']) && count($data['meta']) > 0 || $data['meta'] != '' || in_array($data['type'], array('divider', 'heading'))))
		{
			if(!isset($obj_font_icons))
			{
				$obj_font_icons = new mf_font_icons();
			}

			$class = $data['type'];
			$content = "";

			switch($data['type'])
			{
				case 'checkbox':
					$class .= " type_choice";
				break;

				case 'address':
				case 'local_address':
				case 'email':
				case 'phone':
				case 'text':
				case 'url':
					$class .= " type_text";
				break;
			}

			$symbol_code = (isset($data['symbol']) ? $obj_font_icons->get_symbol_tag(array('symbol' => $data['symbol'])) : "");

			switch($data['type'])
			{
				case 'email':
					$data['meta'] = apply_filters('the_content', "<a href='mailto:".$data['meta']."'>".$data['meta']."</a>");

					$data['meta'] = str_replace(array("<p>", "</p>"), "", $data['meta']);
				break;

				case 'phone':
					$data['meta'] = "<a href='".format_phone_no($data['meta'])."'>".$data['meta']."</a>";
				break;

				case 'url':
					$meta_original = $data['meta'];
					$url_parts = parse_url($data['meta']);

					$data['meta'] = "<a href='".$data['meta']."'>".str_replace("www.", "", $url_parts['host'])."</a>";

					if(!isset($url_parts['host']))
					{
						do_log("host does not exist (".$meta_original." -> ".var_export($url_parts, true).")");
					}
				break;
			}

			switch($data['type'])
			{
				case 'categories':
					if(is_array($data['meta']))
					{
						$content = "<span title='".$data['title']."'>";

							$i = 0;

							foreach($data['meta'] as $category_id)
							{
								if(is_array($category_id) && isset($category_id[0]))
								{
									$category_id = $category_id[0];
								}

								$category_title = get_the_title($category_id);

								$content .= ($i > 0 ? ", " : "").$category_title;

								$category_icon = get_post_meta($category_id, $this->meta_prefix.'category_icon', true);

								$this->product_categories .= "<span>"
									.$obj_font_icons->get_symbol_tag(array(
										'symbol' => $category_icon,
										'class' => "category_".$category_id,
									))
									.$category_title
								."</span>";

								$i++;
							}

						$content .= "</span>";
					}
				break;

				case 'divider':
					$content = "<hr>";
				break;

				case 'file_advanced':
				case 'page':
					$file_suffix = get_file_suffix($data['meta']);

					if($data['type'] == 'file_advanced' && in_array($file_suffix, array('jpg', 'jpeg', 'png', 'gif')))
					{
						$content = "<img src='".$data['meta']."' alt='".$data['title']."'>";

						$class .= " type_image";
					}

					else
					{
						$content = $symbol_code."<a href='".$data['meta']."'>".$data['title']."</a>";
					}
				break;

				case 'location':
					$content = $data['meta'];
				break;

				case 'heading':
					$content = "<h3>".$symbol_code.$data['title']."</h3>";
				break;

				case 'stock':
					$product_amount_left = ($data['meta'] - $this->get_amount_in_carts($this->product_id));

					$content = "<strong>".$symbol_code.$data['title']."</strong><span class='product_amount_left'>".($product_amount_left > 0 ? $product_amount_left : 0)."</span>";
				break;

				default:
					$content = "<strong>".$symbol_code.$data['title']."</strong><span>".$data['meta']."</span>";
				break;
			}

			$this->product_meta[] = array(
				'class' => $class,
				'content' => $content,
			);
		}
	}

	function product_init($data)
	{
		global $wpdb, $obj_font_icons;

		if(!isset($obj_font_icons))
		{
			$obj_font_icons = new mf_font_icons();
		}

		$post = $data['post'];

		$this->product_meta = [];

		$this->product_id = $post->ID;
		$this->product_title = $post->post_title;

		if($post->post_excerpt != '')
		{
			$this->product_description = $post->post_excerpt;
		}

		else
		{
			$this->product_description = shorten_text(array('string' => strip_tags($post->post_content), 'limit' => 120));
		}

		$this->product_has_content = false;
		$this->product_price = $this->product_image = $this->arr_category_id = '';
		$this->product_url = esc_url(get_permalink($this->product_id));

		if($data['single'] == true)
		{
			$this->product_has_content = true;
			$this->product_content = apply_filters('the_content', $post->post_content);
		}

		else if($post->post_content != '')
		{
			$this->product_has_content = true;
		}

		// We want it to work on all screen sizes
		$product_image_size = 'large'; // medium / large / full

		$this->product_image = get_the_post_thumbnail_url($this->product_id, $product_image_size);

		if($this->product_image == '')
		{
			$this->product_image = get_post_meta_file_src(array('post_id' => $this->product_id, 'meta_key' => $this->meta_prefix.'product_image', 'image_size' => $product_image_size, 'single' => $data['single_image']));
		}

		$this->show_in_result = true;
		$this->product_has_email = false;
		$this->number_amount = $this->price_amount = $this->size_amount = 0;

		$this->product_address = $this->product_categories = $this->product_map = $this->product_coordinates = $this->search_url = "";

		if($data['single'] == true)
		{
			//$this->product_form_buy = "";
			//$this->arr_product_property = $this->arr_product_quick = [];
		}

		else
		{
			$this->product_clock = $this->product_data = $this->product_location = "";
		}

		$has_interval = $has_number = false;

		$this->result = $this->get_document_types(array('select' => "ID, post_status, post_title, post_name", 'order' => "menu_order ASC"));

		$rows = $wpdb->num_rows;

		for($i = 0; $i < $rows; $i++)
		{
			$post_id = $this->result[$i]->ID;

			if($data['single'] == true)
			{
				$post_custom_public = get_post_meta($post_id, $this->meta_prefix.'document_public_single', true);
			}

			else
			{
				$post_custom_public = get_post_meta($post_id, $this->meta_prefix.'document_public', true);
			}

			$this->result[$i]->post_custom_public = $post_custom_public;
			$this->result[$i]->post_custom_type = $post_custom_type = get_post_meta($post_id, $this->meta_prefix.'document_type', true);

			if($post_custom_public == 'yes')
			{
				switch($post_custom_type)
				{
					case 'number':
						$this->number_amount++;
					break;

					case 'price':
						$this->price_amount++;
					break;

					case 'size':
						$this->size_amount++;
					break;
				}
			}

			switch($post_custom_type)
			{
				case 'interval':
					$has_interval = true;
				break;

				case 'number':
				case 'price':
				case 'size':
					$has_number = true;
				break;
			}
		}

		/*if($has_interval == true)
		{
			$this->interval_type = check_var('interval_type', 'char');
			$this->interval_range = check_var('interval_range', 'char');

			if($this->interval_range != '')
			{
				list($this->interval_range_min, $this->interval_range_max) = $this->get_interval_min($this->interval_range);
			}
		}*/
	}

	function meta_init($data)
	{
		$r = $data['meta'];

		$this->meta_id = $r->ID;
		$this->meta_title = esc_attr($r->post_title);
		$this->meta_name = $r->post_name;

		$this->meta_type = $r->post_custom_type;
		$this->meta_public = $r->post_custom_public;

		$this->meta_title = get_post_meta_or_default($this->meta_id, $this->meta_prefix.'document_alt_text', true, $this->meta_title);
		$this->meta_symbol = get_post_meta($this->meta_id, $this->meta_prefix.'document_symbol', true);
	}

	function get_distance($coordinates_1, $coordinates_2)
	{
		list($lat_1, $lon_1) = $this->get_lat_long_from_coordinates($coordinates_1);
		list($lat_2, $lon_2) = $this->get_lat_long_from_coordinates($coordinates_2);

		/* v1 */
		/*$earth_radius = 6371000; //meters and your distance will be in meters

		$p1 = ($lon_1 - $lon_2) * cos(.5 * ($lat_1 + $lat_2)); //convert lat/lon to radians
		$p2 = ($lat_1 - $lat_2);
		$distance_1 = $earth_radius * sqrt($p1 * $p1 + $p2 * $p2);*/

		/* v2 */
		//$distance_2 = acos(sin($lat_1) * sin($lat_2) + cos($lat_1) * cos($lat_2) * cos($lon_1 - $lon_2));

		/* v3 */
		$theta = $lon_1 - $lon_2;
		$dist = sin(deg2rad($lat_1)) * sin(deg2rad($lat_2)) + cos(deg2rad($lat_1)) * cos(deg2rad($lat_2)) * cos(deg2rad($theta));
		$dist = acos($dist);
		$dist = rad2deg($dist);
		$distance = $dist * 60 * 1.1515 * 1.609344; //kilometers

		return $distance;
	}

	function get_lat_long_from_coordinates($coordinates)
	{
		return explode(", ", str_replace(array("(", ")"), "", $coordinates));
	}
}

if(class_exists('mf_import'))
{
	class mf_webshop_import extends mf_import
	{
		public $obj_webshop;
		public $prefix;
		public $table = "posts";
		public $post_type;
		public $arr_actions = array('import');
		public $columns = [];
		public $arr_type = array(
			'description',
			'number',
			'price',
			'stock',
			'cart_max',
			'size',
			'interval',
			//'checkbox',
			'email',
			'url',
			'date',
			'clock',
			'gps',
			'address',
			'local_address',
			'phone',
		);
		public $unique_columns = array(
			'post_title',
		);

		function get_defaults()
		{
			global $wpdb, $obj_webshop;

			if(!isset($obj_webshop))
			{
				$this->obj_webshop = $obj_webshop = new mf_webshop();
			}

			else
			{
				$this->obj_webshop = $obj_webshop;
			}

			$this->prefix = $wpdb->base_prefix;
			$this->post_type = $this->obj_webshop->post_type_products;
			$this->columns = array(
				'post_title' => __("Title", 'lang_webshop'),
				'post_content' => __("Content", 'lang_webshop'),
			);

			foreach($this->arr_type as $type)
			{
				$result = $this->obj_webshop->get_post_type_info(array('type' => $type, 'single' => false));

				foreach($result as $r)
				{
					$this->columns[$r->post_name] = esc_attr($r->post_title);
				}
			}
		}

		function get_external_value(&$strRowField, &$value)
		{
			$saved_option = false;

			foreach($this->arr_type as $type)
			{
				$result = $this->obj_webshop->get_post_type_info(array('type' => $type, 'single' => false));

				foreach($result as $r)
				{
					if($strRowField == $r->post_name)
					{
						$this->query_option[$this->obj_webshop->meta_prefix.$r->post_name] = $value;

						$saved_option = true;
					}
				}
			}

			if($saved_option == true)
			{
				$value = "";
			}
		}
	}
}

if(class_exists('RWMB_Field') && class_exists('RWMB_Text_Field'))
{
	class RWMB__Field extends RWMB_Field{}

	class RWMB_Address_Field extends RWMB_Text_Field
	{
		static public function html($meta, $field)
		{
			return "<input type='text' name='".$field['field_name']."' id='".$field['id']."' value='".$meta."' class='rwmb-text rwmb-address maps_location'>";
		}
	}

	/*class RWMB_Categories_Field extends RWMB_Field
	{
		static public function html($meta, $field)
		{
			//Do nothing here since this is shown in the UI for mf_products if there are any mf_categories
		}
	}*/

	class RWMB_Coordinates_Field extends RWMB_Text_Field
	{
		static public function html($meta, $field)
		{
			return input_hidden(array('name' => $field['field_name'], 'value' => $meta, 'xtra' => "class='maps_coordinates'"));
		}
	}

	class RWMB_Custom_Categories_Field extends RWMB_Text_Field
	{
		static public function html($meta, $field)
		{
			global $wpdb, $obj_webshop;

			if(!isset($obj_webshop))
			{
				$obj_webshop = new mf_webshop();
			}

			$post_name = str_replace($obj_webshop->meta_prefix, "", $field['id']);
			$post_id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM ".$wpdb->posts." WHERE post_type = %s AND post_name = %s", $obj_webshop->post_type_document_type, $post_name));

			$arr_data = [];
			get_post_children(array(
				'add_choose_here' => true,
				'post_type' => $obj_webshop->post_type_custom_categories,
				'join' => " INNER JOIN ".$wpdb->postmeta." ON ".$wpdb->posts.".ID = ".$wpdb->postmeta.".post_id AND meta_key = '".$obj_webshop->meta_prefix."document_type'",
				'where' => "meta_value = '".esc_sql($post_id)."'",
				//'debug' => true,
			), $arr_data);

			return show_select(array('data' => $arr_data, 'name' => $field['field_name'], 'value' => $meta, 'class' => "rwmb-select-wrapper", 'xtra' => self::render_attributes($field['attributes']))); //, 'required' => true
		}
	}

	class RWMB_Description_Field extends RWMB_Textarea_Field{}

	class RWMB_Content_Field extends RWMB_Textarea_Field
	{
		static public function html($meta, $field)
		{
			$attributes = self::get_attributes($field, $meta);

			return sprintf("<textarea %s>%s</textarea>", self::render_attributes($attributes), $meta);
		}
	}

	class RWMB_Event_Field extends RWMB_Text_Field
	{
		static public function html($meta, $field)
		{
			if(is_plugin_active("mf_calendar/index.php"))
			{
				global $obj_calendar;

				if(!isset($obj_calendar))
				{
					$obj_calendar = new mf_calendar();
				}

				$arr_data = [];
				get_post_children(array('add_choose_here' => true, 'post_type' => $obj_calendar->post_type), $arr_data);

				return show_select(array('data' => $arr_data, 'name' => $field['field_name'], 'value' => $meta, 'class' => "rwmb-select-wrapper", 'suffix' => get_option_page_suffix(array('post_type' => $obj_calendar->post_type, 'value' => $meta)), 'xtra' => self::render_attributes($field['attributes'])));
			}

			else
			{
				return "<p>".sprintf(__("You have to install the plugin %s first", 'lang_webshop'), "MF Calendar")."</p>";
			}
		}
	}

	class RWMB_Ghost_Field extends RWMB_Checkbox_Field
	{
		static public function html($meta, $field)
		{
			return "<input type='checkbox' name='".$field['field_name']."' id='".$field['id']."' value='1'".checked($meta == 1, true, false)." class='rwmb-checkbox rwmb-ghost'>";
		}
	}

	class RWMB_Interval_Field extends RWMB_Field
	{
		static public function html($meta, $field)
		{
			return sprintf(
				"<input type='text' name='%s' id='%s' value='%s' class='rwmb-text rwmb-interval' pattern='[\d-]*' placeholder='5-25&hellip;'%s>",
				$field['field_name'],
				$field['id'],
				$meta,
				self::render_attributes($field['attributes'])
			);
		}
	}

	class RWMB_Local_Address_Field extends RWMB_Text_Field
	{
		static public function html($meta, $field)
		{
			return "<input type='text' name='".$field['field_name']."' id='".$field['id']."' value='".$meta."' class='rwmb-text rwmb-local_address maps_location'>";
		}
	}

	class RWMB_Location_Field extends RWMB_Select_Field
	{
		public static function html($meta, $field)
		{
			$options = self::transform_options($field['options']);
			$attributes = self::call('get_attributes', $field, $meta);
			$attributes['data-selected'] = $meta;
			$walker = new RWMB_Walker_Select( $field, $meta );

			$attributes['class'] .= " mf_form_field multiselect";

			do_action('init_multiselect');

			$output = sprintf(
				"<select %s>",
				self::render_attributes($attributes)
			);

				if(!$field['multiple'] && $field['placeholder'])
				{
					$output .= "<option value=''>".esc_html($field['placeholder'])."</option>";
				}

				$output .= $walker->walk($options, $field['flatten'] ? -1 : 0)
			."</select>"
			.self::get_select_all_html($field);

			return $output;
		}
	}

	class RWMB_Overlay_Field extends RWMB_Page_Field{}

	class RWMB_Price_Field extends RWMB_Field
	{
		static public function html($meta, $field)
		{
			return sprintf(
				"<input type='number' name='%s' id='%s' value='%s' class='rwmb-price'%s>",
				$field['field_name'],
				$field['id'],
				$meta,
				self::render_attributes($field['attributes'])
			);
		}
	}

	class RWMB_Size_Field extends RWMB_Field
	{
		static public function html($meta, $field)
		{
			return sprintf(
				"<input type='number' name='%s' id='%s' value='%s' class='rwmb-size'%s>",
				$field['field_name'],
				$field['id'],
				$meta,
				self::render_attributes($field['attributes'])
			);
		}
	}

	if(!class_exists('RWMB_Social_Field'))
	{
		class RWMB_Social_Field extends RWMB_Field
		{
			static public function html($meta, $field)
			{
				if(is_plugin_active("mf_social_feed/index.php"))
				{
					global $obj_social_feed;

					if(!isset($obj_social_feed))
					{
						$obj_social_feed = new mf_social_feed();
					}

					$arr_data = [];
					get_post_children(array('add_choose_here' => true, 'post_type' => $obj_social_feed->post_type), $arr_data);

					return show_select(array('data' => $arr_data, 'name' => $field['field_name'], 'value' => $meta, 'class' => "rwmb-select-wrapper", 'suffix' => get_option_page_suffix(array('post_type' => $obj_social_feed->post_type, 'value' => $meta)), 'xtra' => self::render_attributes($field['attributes'])));
				}

				else
				{
					return "<p>".sprintf(__("You have to install the plugin %s first", 'lang_webshop'), "MF Social Feed")."</p>";
				}
			}
		}
	}

	class RWMB_Stock_Field extends RWMB_Field
	{
		static public function html($meta, $field)
		{
			return sprintf(
				"<input type='number' name='%s' id='%s' value='%s' class='rwmb-stock'%s>",
				$field['field_name'],
				$field['id'],
				$meta,
				self::render_attributes($field['attributes'])
			);
		}
	}
}

class mf_webshop_export extends mf_export
{
	function get_defaults()
	{
		$this->plugin = "mf_webshop";
		$this->name = "webshop";
	}

	function fetch_request_xtra()
	{
		//$this->arr_columns = check_var('arrColumns');
	}

	/*function get_form_xtra()
	{
		global $obj_webshop;

		$out = show_select(array('data' => $obj_webshop->get_columns_for_select(), 'name' => 'arrColumns[]', 'text' => __("Columns", 'lang_webshop'), 'value' => $this->arr_columns));

		return $out;
	}*/

	function get_export_data()
	{
		global $wpdb, $obj_webshop;

		/*if(!is_array($this->arr_columns) || count($this->arr_columns) == 0 || in_array('webshopCountry', $this->arr_columns))
		{
			$arr_countries = $obj_webshop->get_countries_for_select();
		}*/

		$result = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_parent FROM ".$wpdb->posts." WHERE post_type = %s AND post_status = %s AND post_password = '' GROUP BY ID", $obj_webshop->post_type_orders, 'publish'));

		if($wpdb->num_rows > 0)
		{
			//$arr_columns = $obj_webshop->get_columns_for_select();

			$data_temp = [];

			/*foreach($arr_columns as $key => $value)
			{
				if(!is_array($this->arr_columns) || count($this->arr_columns) == 0 || in_array($key, $this->arr_columns))
				{
					$data_temp[] = $arr_columns[$key];
				}
			}*/

			$data_temp[] = __("ID", 'lang_webshop');
			$data_temp[] = __("Parent", 'lang_webshop');
			$data_temp[] = __("Title", 'lang_webshop');
			//$data_temp[] = __("Date", 'lang_webshop');
			$data_temp[] = __("Products", 'lang_webshop');
			$data_temp[] = __("E-mail", 'lang_webshop');
			$data_temp[] = __("Phone", 'lang_webshop');
			$data_temp[] = __("Address", 'lang_webshop');
			$data_temp[] = __("Status", 'lang_webshop');
			$data_temp[] = __("Payment", 'lang_webshop');
			$data_temp[] = __("Total", 'lang_webshop');

			if(get_option('setting_webshop_tax_display') == 'yes')
			{
				$data_temp[] = __("Tax", 'lang_webshop');
			}

			$this->data[] = $data_temp;

			foreach($result as $r)
			{
				$order_id = $r->ID;
				$order_title = esc_attr($r->post_title);
				$order_parent = $r->post_parent;

				$data_temp = [];

				/*$has_data = false;

				foreach($arr_columns as $key => $value)
				{
					if(!is_array($this->arr_columns) || count($this->arr_columns) == 0 || in_array($key, $this->arr_columns))
					{
						switch($key)
						{
							case 'webshopMemberID':
							case 'webshopZipCode':
								if($r[$key] > 0)
								{
									$data_temp[] = $r[$key];

									$has_data = true;
								}

								else
								{
									$data_temp[] = "";
								}
							break;

							case 'webshopCountry':
								if($r[$key] > 0 && isset($arr_countries[$r[$key]]))
								{
									$data_temp[] = $arr_countries[$r[$key]];

									$has_data = true;
								}

								else
								{
									$data_temp[] = "";
								}
							break;

							default:
								if($r[$key] != '')
								{
									$has_data = true;
								}

								$data_temp[] = $r[$key];
							break;
						}
					}
				}

				if($has_data == true)
				{
					$this->data[] = $data_temp;
				}*/

				// Products
				########################
				$str_products = "";

				$arr_products = get_post_meta($order_id, $obj_webshop->meta_prefix.'products', true);

				if(is_array($arr_products) && count($arr_products) > 0)
				{
					foreach($arr_products as $key => $arr_product)
					{
						$arr_product_checkout_information = get_post_meta($arr_product['id'], $obj_webshop->meta_prefix.'product_checkout_information', false);

						if(is_array($arr_product_checkout_information) && count($arr_product_checkout_information) > 0)
						{
							$product_id_temp = $product_amount_temp = "";

							$arr_checkout_information = $obj_webshop->get_checkout_information();

							for($i = 0; $i < $arr_product['amount']; $i++)
							{
								if($arr_product['id'] != $product_id_temp || $i != $product_amount_temp)
								{
									if($product_id_temp != '' || $product_amount_temp != '')
									{
										$str_products .= "\n";
									}

									$str_products .= get_the_title($arr_product['id'])." #".($i + 1)."\n";
								}

								foreach($arr_product_checkout_information as $checkout_name)
								{
									$meta_key = $checkout_name.'_'.$arr_product['id'].'_'.$i;

									$order_detail = get_post_meta($order_id, $obj_webshop->meta_prefix.'checkout_name_'.$meta_key, true);

									$str_products .= $arr_checkout_information[$checkout_name]['name'].": ";

										if(in_array($arr_checkout_information[$checkout_name]['type'], ['checkbox_multiple', 'select_multiple']))
										{
											$j = 0;

											if(is_array($order_detail))
											{
												foreach($order_detail as $key => $value)
												{
													$str_products .= ($j > 0 ? ", " : "").$arr_checkout_information[$checkout_name]['data'][$value];

													$j++;
												}
											}
										}

										else
										{
											$str_products .= (is_array($order_detail) ? var_export($order_detail, true) : $order_detail);
										}

									$str_products .= "\n";
								}

								$product_id_temp = $arr_product['id'];
								$product_amount_temp = $i;
							}

							if($product_id_temp != '' || $product_amount_temp != '')
							{
								$str_products .= "\n";
							}
						}

						/*if(isset($arr_product['id']) && $arr_product['id'] > 0)
						{
							$str_products .= get_the_title($arr_product['id']).": ".$arr_product['amount']."\n";
						}*/

						/*else
						{
							echo "<p>".__("Nothing in the cart so far", 'lang_webshop')."</p>";
						}*/
					}
				}
				########################

				// Details
				########################
				$str_email = $str_phone = $str_address = "";

				$obj_encryption = new mf_encryption('mf_webshop');
				$obj_webshop->order_details = [];

				$obj_webshop->order_cart_hash = get_post_meta($order_id, $obj_webshop->meta_prefix.'cart_hash', true);

				foreach($obj_webshop->arr_meta_keys as $meta_key)
				{
					$obj_webshop->order_details[$meta_key] = get_post_meta($order_id, $obj_webshop->meta_prefix.$meta_key, true);

					if($obj_webshop->order_details[$meta_key] != '')
					{
						$obj_webshop->order_details[$meta_key] = $obj_encryption->decrypt($obj_webshop->order_details[$meta_key], md5($obj_webshop->order_cart_hash));
					}
				}

				if($obj_webshop->order_details['contact_email'] != '')
				{
					$str_email = $obj_webshop->order_details['contact_email'];
				}

				if($obj_webshop->order_details['contact_phone'] != '')
				{
					$str_phone = $obj_webshop->order_details['contact_phone'];
				}

				if($obj_webshop->order_details['address_street'] != '' || $obj_webshop->order_details['address_zip'] != '' || $obj_webshop->order_details['address_city'] != '')
				{
					$str_address = $obj_webshop->order_details['address_street'].", ".$obj_webshop->order_details['address_zip']." ".$obj_webshop->order_details['address_city'];
				}
				########################

				// Status
				########################
				$order_status = get_post_meta($order_id, $obj_webshop->meta_prefix.'order_status', true);

				$order_status = get_post_meta($order_id, $obj_webshop->meta_prefix.'order_status', true);
				$arr_order_status = $obj_webshop->get_order_status_for_select();

				$str_status = $arr_order_status[$order_status];
				########################

				// Payment
				########################
				$post_meta = get_post_meta($order_id, $obj_webshop->meta_prefix.'payment_method', true);

				$str_payment = $obj_webshop->get_payment_method_name($post_meta);
				########################

				// Total
				########################
				$str_total = "";

				$post_meta = get_post_meta($order_id, $obj_webshop->meta_prefix.'total_sum', true);

				if($post_meta > 0)
				{
					$paid_currency = get_post_meta($order_id, $obj_webshop->meta_prefix.'paid_currency', true);
					$paid_tax_display = get_post_meta_or_default($order_id, $obj_webshop->meta_prefix.'paid_tax_display', true, get_option('setting_webshop_tax_display', 'yes'));

					$paid_tax_display_prefix = ($paid_tax_display == 'yes' ? __("excl. tax", 'lang_webshop') : __("incl. tax", 'lang_webshop'));

					$str_total = $post_meta." ".$paid_currency." ".$paid_tax_display_prefix;
				}
				########################

				$data_temp[] = $order_id;
				$data_temp[] = $order_parent;
				$data_temp[] = $order_title;
				//$data_temp[] = $r->post_modified;

				$data_temp[] = $str_products;
				$data_temp[] = $str_email;
				$data_temp[] = $str_phone;
				$data_temp[] = $str_address;
				$data_temp[] = $str_status;
				$data_temp[] = $str_payment;
				$data_temp[] = $str_total;

				if(get_option('setting_webshop_tax_display') == 'yes')
				{
					$str_tax = "";

					$post_meta = get_post_meta($order_id, $obj_webshop->meta_prefix.'total_tax', true);

					if($post_meta > 0)
					{
						$paid_currency = get_post_meta($order_id, $obj_webshop->meta_prefix.'paid_currency', true);
						$paid_tax_display = get_post_meta_or_default($order_id, $obj_webshop->meta_prefix.'paid_tax_display', true, get_option('setting_webshop_tax_display', 'yes'));

						$paid_tax_display_prefix = ($paid_tax_display == 'yes' ? __("excl. tax", 'lang_webshop') : __("incl. tax", 'lang_webshop'));

						$str_tax = $post_meta." ".$paid_currency." ".$paid_tax_display_prefix;
					}

					$data_temp[] = $str_tax;
				}

				$this->data[] = $data_temp;
			}
		}
	}
}