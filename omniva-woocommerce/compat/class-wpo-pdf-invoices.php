<?php
class OmnivaLt_Compat_Wpo_Pdf_Invoices
{
  private const DELIVERY_ADDRESS_SETTING = 'omnivalt_display_delivery_address';

  public static function add_delivery_address_setting( $fields, $option_name )
  {
    foreach ( $fields as $index => $field ) {
      if ( ($field['id'] ?? '') !== 'display_shipping_address' ) {
        continue;
      }

      array_splice($fields, $index + 1, 0, array(array(
        'type' => 'setting',
        'id' => self::DELIVERY_ADDRESS_SETTING,
        'title' => __('Display Omniva delivery address', 'omnivalt'),
        'callback' => 'select',
        'section' => $field['section'],
        'args' => array(
          'option_name' => $option_name,
          'id' => self::DELIVERY_ADDRESS_SETTING,
          'default' => 'yes',
          'options' => array(
            'yes' => __('Yes', 'omnivalt'),
            'no' => __('No', 'omnivalt'),
          ),
        ),
      )));
      break;
    }

    return $fields;
  }

  public static function place_delivery_address_setting( $categories, $format, $document )
  {
    if ( $format !== 'pdf' || $document->get_type() !== 'invoice'
      || ! isset($categories['document_details']['members']) ) {
      return $categories;
    }

    $members = &$categories['document_details']['members'];
    $index = array_search('display_shipping_address', $members, true);
    if ( $index !== false ) {
      array_splice($members, $index + 1, 0, array(self::DELIVERY_ADDRESS_SETTING));
    }

    return $categories;
  }

  public static function format_shipping_total( $totals, $order, $document_type )
  {
    if ( $document_type !== 'invoice' || ! ($order instanceof WC_Order)
      || ! isset($totals['shipping']['value']) || ! is_string($totals['shipping']['value']) ) {
      return $totals;
    }

    $has_omniva = false;
    $names = array();
    foreach ( $order->get_shipping_methods() as $item ) {
      if ( $item->get_method_id() === 'omnivalt' ) {
        $has_omniva = true;
        $names[] = 'Omniva';
      } else {
        $names[] = $item->get_name();
      }
    }
    if ( ! $has_omniva ) {
      return $totals;
    }

    /* translators: %s: shipping provider name. */
    $via = esc_html(sprintf(__('via %s', 'woocommerce'), implode(', ', array_unique($names))));
    $value = $totals['shipping']['value'];
    if ( $value === $order->get_shipping_method() ) {
      // WooCommerce uses the method name alone for zero-cost shipping.
      $totals['shipping']['value'] = $via;
    } else {
      $updated = preg_replace_callback(
        '~(<small class="shipped_via">).*?(</small>)~s',
        function ( $matches ) use ( $via ) {
          return $matches[1] . $via . $matches[2];
        },
        $value,
        1
      );
      if ( $updated !== null ) {
        $totals['shipping']['value'] = $updated;
      }
    }

    return $totals;
  }

  public static function render_delivery_details( $document_type, $order )
  {
    if ( $document_type !== 'invoice' || ! ($order instanceof WC_Order) ) {
      return;
    }

    $settings = get_option('wpo_wcpdf_documents_settings_invoice', array());
    if ( ($settings[self::DELIVERY_ADDRESS_SETTING] ?? 'yes') !== 'yes' ) {
      return;
    }

    $shipping_item = null;
    foreach ( $order->get_shipping_methods() as $item ) {
      if ( $item->get_method_id() === 'omnivalt' ) {
        $shipping_item = $item;
        break;
      }
    }
    if ( $shipping_item === null ) {
      return;
    }

    $method_id = OmnivaLt_Omniva_Order::get_method($order->get_id());
    $method_key = is_string($method_id) ? OmnivaLt_Omniva_Order::get_method_key_from_id($method_id) : '';
    $method = OmnivaLt_Method::get_by_key($method_key);
    $country = $order->get_shipping_country() ?: $order->get_billing_country();
    $label = $method['display_by_country'][$country]['front_title'] ?? $method['front_title'] ?? $shipping_item->get_name();
    $details = '';

    if ( ! empty($method['terminals_type']) ) {
      $terminal_id = OmnivaLt_Omniva_Order::get_terminal_id($order->get_id());
      $terminal_name = false;
      if ( is_scalar($terminal_id) && (string) $terminal_id !== '' ) {
        if ( OmnivaLt_Picapac::is_terminal_id($terminal_id) ) {
          $label = OmnivaLt_Picapac::get_label();
        } else {
          $terminal_name = OmnivaLt_Terminals::get_terminal_name($terminal_id, true);
        }
      }

      if ( $terminal_name !== false && $terminal_name !== '' ) {
        $details = '<br />' . esc_html($terminal_name);
      }
    } else {
      $address = $order->get_address('shipping');
      unset($address['first_name'], $address['last_name'], $address['company'], $address['phone']);

      if ( ! empty($address['address_1']) || ! empty($address['address_2']) || ! empty($address['city']) || ! empty($address['postcode']) ) {
        $formatted = WC()->countries->get_formatted_address($address);
        if ( $formatted !== '' ) {
          $details = '<br />' . wp_kses($formatted, array('br' => array()));
        }
      }
    }

    echo '<p class="omnivalt-pdf-delivery" style="padding-top: 6px;"><strong>'
      . esc_html__('Delivery method:', 'omnivalt') . ' ' . esc_html($label) . '</strong>' . $details . '</p>';
  }
}
