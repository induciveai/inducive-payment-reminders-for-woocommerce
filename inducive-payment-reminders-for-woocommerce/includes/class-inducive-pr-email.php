<?php
/**
 * The reminder email.
 *
 * @package Inducive_Payment_Reminders
 */

defined( 'ABSPATH' ) || exit;

class Inducive_PR_Email extends WC_Email {

	public function __construct() {
		$this->id             = 'inducive_pr_reminder';
		$this->title          = __( 'Payment reminder (sent by hand)', 'inducive-payment-reminders-for-woocommerce' );
		$this->description    = __( 'Sent only when you preview it on an unpaid order and click Send.', 'inducive-payment-reminders-for-woocommerce' );
		$this->customer_email = true;
		$this->manual         = true;
		$this->placeholders   = array( '{order_number}' => '' );
		parent::__construct();
		$this->email_type = 'html';
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'subject'            => array(
				'title'       => __( 'Subject', 'inducive-payment-reminders-for-woocommerce' ),
				'type'        => 'text',
				'placeholder' => $this->get_default_subject(),
				'default'     => '',
			),
			'heading'            => array(
				'title'       => __( 'Email heading', 'inducive-payment-reminders-for-woocommerce' ),
				'type'        => 'text',
				'placeholder' => $this->get_default_heading(),
				'default'     => '',
			),
			'additional_content' => array(
				'title'       => __( 'Extra payment instructions', 'inducive-payment-reminders-for-woocommerce' ),
				'description' => __( 'Shown below the instructions of the order\'s payment method. Use it if that method has none.', 'inducive-payment-reminders-for-woocommerce' ),
				'type'        => 'textarea',
				'css'         => 'width:100%; max-width:400px; height:90px;',
				'default'     => '',
			),
		);
	}

	public function get_default_subject() {
		return __( 'Payment reminder for order {order_number} from {site_title}', 'inducive-payment-reminders-for-woocommerce' );
	}

	public function get_default_heading() {
		return __( 'Payment reminder', 'inducive-payment-reminders-for-woocommerce' );
	}

	public function get_default_additional_content() {
		return '';
	}

	// In the shop's language, as WooCommerce's own customer emails are, not the sending admin's.
	public function build( $order ) {
		$this->setup_locale();
		$this->object                         = $order;
		$this->recipient                      = $order->get_billing_email();
		$this->placeholders['{order_number}'] = $order->get_order_number();

		$to      = $this->get_recipient();
		$message = array(
			'to'          => $to,
			'subject'     => $this->get_subject(),
			'headers'     => $this->get_headers(),
			'content'     => $this->get_content(),
			'attachments' => array_values( array_filter( (array) $this->get_attachments() ) ),
			'can_send'    => $to && $this->says_how_to_pay(),
		);
		$this->restore_locale();
		return $message;
	}

	public function send_message( $message ) {
		$this->setup_locale();
		$sent = $this->send( $message['to'], $message['subject'], $message['content'], $message['headers'], $message['attachments'] );
		$this->restore_locale();
		return $sent;
	}

	/**
	 * The body as WC_Email::send() will deliver it.
	 */
	public function preview_html( $content ) {
		$this->setup_locale();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied so the preview matches send().
		$html = apply_filters( 'woocommerce_mail_content', $this->style_inline( $content ) );
		$this->restore_locale();
		return $html;
	}

	public function get_content_html() {
		$order = $this->object;
		ob_start();
		wc_get_template( 'emails/email-header.php', array( 'email_heading' => $this->get_heading() ) );

		$name = trim( $order->get_billing_first_name() );
		/* translators: %s: customer first name. */
		$greeting = $name ? sprintf( __( 'Hi %s,', 'inducive-payment-reminders-for-woocommerce' ), $name ) : __( 'Hi,', 'inducive-payment-reminders-for-woocommerce' );
		echo '<p>' . esc_html( $greeting ) . '</p>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: order number, 2: order date. */
				__( 'We have not yet recorded payment for your order %1$s, placed on %2$s.', 'inducive-payment-reminders-for-woocommerce' ),
				$order->get_order_number(),
				wc_format_datetime( $order->get_date_created() )
			)
		) . '</p>';
		echo '<p><strong>' . esc_html__( 'Amount due:', 'inducive-payment-reminders-for-woocommerce' ) . '</strong> ';
		echo wp_kses_post( wc_price( inducive_pr_amount_due( $order ), array( 'currency' => $order->get_currency() ) ) ) . '</p>';

		if ( $this->gateway_instructions() || $this->bank_accounts() ) {
			echo '<h2>' . esc_html__( 'How to pay', 'inducive-payment-reminders-for-woocommerce' ) . '</h2>';
			echo wp_kses_post( wpautop( wptexturize( $this->gateway_instructions() ) ) );
			foreach ( $this->bank_accounts() as $account ) {
				echo '<p>' . implode( '<br>', array_map( 'esc_html', $account ) ) . '</p>';
			}
		}
		if ( $order->needs_payment() ) {
			echo '<p><a href="' . esc_url( $order->get_checkout_payment_url() ) . '">' . esc_html__( 'Pay for this order online', 'inducive-payment-reminders-for-woocommerce' ) . '</a></p>';
		}
		echo wp_kses_post( wpautop( wptexturize( $this->get_additional_content() ) ) );
		echo '<p>' . esc_html__( 'If you have already paid, thank you. Please reply to this email so we can check.', 'inducive-payment-reminders-for-woocommerce' ) . '</p>';

		wc_get_template( 'emails/email-footer.php', array( 'email' => $this ) );
		return ob_get_clean();
	}

	private function says_how_to_pay() {
		return $this->gateway_instructions() || $this->bank_accounts() || $this->object->needs_payment() || trim( $this->get_additional_content() );
	}

	private function gateway_instructions() {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$method   = $this->object->get_payment_method();
		return isset( $gateways[ $method ] ) ? trim( (string) $gateways[ $method ]->get_option( 'instructions' ) ) : '';
	}

	private function bank_accounts() {
		if ( 'bacs' !== $this->object->get_payment_method() ) {
			return array();
		}
		$labels   = array(
			'account_name'   => __( 'Account name', 'inducive-payment-reminders-for-woocommerce' ),
			'bank_name'      => __( 'Bank', 'inducive-payment-reminders-for-woocommerce' ),
			'account_number' => __( 'Account number', 'inducive-payment-reminders-for-woocommerce' ),
			'sort_code'      => __( 'Sort or routing code', 'inducive-payment-reminders-for-woocommerce' ),
			'iban'           => __( 'IBAN', 'inducive-payment-reminders-for-woocommerce' ),
			'bic'            => __( 'BIC / Swift', 'inducive-payment-reminders-for-woocommerce' ),
		);
		$accounts = array();
		foreach ( (array) get_option( 'woocommerce_bacs_accounts', array() ) as $account ) {
			$lines = array();
			foreach ( $labels as $key => $label ) {
				if ( ! empty( $account[ $key ] ) ) {
					$lines[] = $label . ': ' . wp_unslash( $account[ $key ] );
				}
			}
			if ( $lines ) {
				$accounts[] = $lines;
			}
		}
		return $accounts;
	}
}
