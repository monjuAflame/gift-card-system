<?php
/**
 * Elementor Widget Class
 * File: includes/class-elementor-widget.php
 */

if (!defined('ABSPATH')) {
    exit;
}

class GCS_Elementor_Widget {
    
    public static function register() {
        add_action('elementor/widgets/register', array(__CLASS__, 'register_widgets'));
    }
    
    public static function register_widgets($widgets_manager) {
        require_once GCS_DIR . 'includes/widgets/gift-card-widget.php';
        $widgets_manager->register(new \GCS_Gift_Card_Widget());
    }
}

/**
 * Gift Card Elementor Widget
 * File: includes/widgets/gift-card-widget.php
 */
class GCS_Gift_Card_Widget extends \Elementor\Widget_Base {
    
    public function get_name() {
        return 'gcs_gift_card';
    }
    
    public function get_title() {
        return 'Gift Card Form';
    }
    
    public function get_icon() {
        return 'eicon-product';
    }
    
    public function get_categories() {
        return array('general');
    }
    
    protected function register_controls() {
        
        // Content Section
        $this->start_controls_section(
            'content_section',
            array(
                'label' => 'Settings',
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            )
        );
        
        // Get all gift cards
        $gift_cards = get_posts(array(
            'post_type' => 'gift_card',
            'posts_per_page' => -1,
            'post_status' => 'publish'
        ));
        
        $options = array('' => 'Select Gift Card');
        foreach ($gift_cards as $card) {
            $options[$card->ID] = $card->post_title;
        }
        
        $this->add_control(
            'gift_card_id',
            array(
                'label' => 'Select Gift Card',
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => $options,
                'default' => '',
            )
        );
        
        $this->add_control(
            'show_image',
            array(
                'label' => 'Show Gift Card Image',
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => 'Yes',
                'label_off' => 'No',
                'return_value' => 'yes',
                'default' => 'yes',
            )
        );
        
        $this->add_control(
            'show_description',
            array(
                'label' => 'Show Description',
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => 'Yes',
                'label_off' => 'No',
                'return_value' => 'yes',
                'default' => 'yes',
            )
        );
        
        $this->end_controls_section();
        
        // Style Section
        $this->start_controls_section(
            'style_section',
            array(
                'label' => 'Style',
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            )
        );
        
        $this->add_control(
            'form_background',
            array(
                'label' => 'Form Background',
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#ffffff',
                'selectors' => array(
                    '{{WRAPPER}} .gcs-form-wrapper' => 'background-color: {{VALUE}}',
                ),
            )
        );
        
        $this->add_control(
            'button_color',
            array(
                'label' => 'Button Color',
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#007bff',
                'selectors' => array(
                    '{{WRAPPER}} .gcs-submit-btn' => 'background-color: {{VALUE}}',
                ),
            )
        );
        
        $this->end_controls_section();
    }
    
    protected function render() {
        $settings = $this->get_settings_for_display();
        $gift_card_id = $settings['gift_card_id'];
        
        if (empty($gift_card_id)) {
            if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
                echo '<div class="gcs-notice">Please select a gift card from the widget settings.</div>';
            }
            return;
        }
        
        $gift_card = get_post($gift_card_id);
        
        if (!$gift_card) {
            return;
        }
        
        echo '<div class="gcs-elementor-widget">';
        
        // Show gift card image
        if ($settings['show_image'] === 'yes' && has_post_thumbnail($gift_card_id)) {
            echo '<div class="gcs-widget-image">';
            echo get_the_post_thumbnail($gift_card_id, 'large');
            echo '</div>';
        }
        
        // Show gift card title
        echo '<h2 class="gcs-widget-title">' . esc_html($gift_card->post_title) . '</h2>';
        
        // Show gift card description
        if ($settings['show_description'] === 'yes' && !empty($gift_card->post_content)) {
            echo '<div class="gcs-widget-description">';
            echo wpautop($gift_card->post_content);
            echo '</div>';
        }
        
        // Render the form
        $form_handler = new GCS_Form_Handler();
        echo $form_handler->render_form($gift_card_id);
        
        echo '</div>';
    }
}