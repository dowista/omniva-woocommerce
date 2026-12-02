<?php
class OmnivaLt_Compat_Wpo_Pdf_Invoices
{
  public static function init()
  {
    add_action('wpo_wcpdf_before_document_notes', array(__CLASS__, 'render_delivery_details'), 10, 2);
  }

  public static function render_delivery_details( $document_type, $order )
  {
    if ( $document_type !== 'invoice' || ! ($order instanceof WC_Order) ) {
      return;
    }

    $method = OmnivaLt_Omniva_Order::get_method($order->get_id());
    if ( ! is_string($method) || $method === '' ) {
      return;
    }

    $method_key = OmnivaLt_Omniva_Order::get_method_key_from_id($method);
    $details = '';

    if ( $method_key === 'pt' ) {
      $label = __('Omniva parcel terminal', 'omnivalt');
      $terminal_id = OmnivaLt_Omniva_Order::get_terminal_id($order->get_id());
      $terminal = $terminal_id ? OmnivaLt_Terminals::get_terminal_details($terminal_id) : false;

      if ( $terminal ) {
        foreach ( $terminal as $line ) {
          if ( $line !== '' ) {
            $details .= '<br />' . esc_html($line);
          }
        }
      }
    } elseif ( in_array($method_key, array('c', 'cp'), true) ) {
      $label = __('Omniva courier', 'omnivalt');
      $address = $order->get_address('shipping');
      unset($address['first_name'], $address['last_name'], $address['company'], $address['phone']);

      if ( ! empty($address['address_1']) || ! empty($address['address_2']) || ! empty($address['city']) || ! empty($address['postcode']) ) {
        $formatted = WC()->countries->get_formatted_address($address);
        if ( $formatted !== '' ) {
          $details = '<br />' . wp_kses($formatted, array('br' => array()));
        }
      }
    } else {
      return;
    }

    echo '<p class="omnivalt-pdf-delivery"><strong>' . esc_html__('Delivery:', 'omnivalt') . '</strong> '
      . esc_html($label) . $details . '</p>';
  }
}
