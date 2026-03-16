<?php
/**
 * Elementor Widget for Gift Card System
 */

if (!defined('ABSPATH')) {
    exit;
}

class GCS_Elementor_Widget extends \Elementor\Widget_Base {
    
    public function get_name() {
        return 'gcs_gift_card';
    }
    
    public function get_title() {
        return 'Gift Card Form';
    }
    
    public function get_icon() {
        return 'eicon-product-price';
    }
    
    public function get_categories() {
        return array('general');
    }
    
    public function get_keywords() {
        return array('gift', 'card', 'voucher', 'cadeaubon');
    }
    
    protected function register_controls() {
        $this->start_controls_section(
            'content_section',
            array(
                'label' => 'Settings',
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            )
        );
        
        $gift_cards = get_posts(array(
            'post_type' => 'gift_card',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC'
        ));
        
        $options = array('0' => 'Use default settings');
        foreach ($gift_cards as $card) {
            $options[$card->ID] = $card->post_title;
        }
        
        $this->add_control(
            'gift_card_id',
            array(
                'label' => 'Select Gift Card',
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => '0',
                'options' => $options,
            )
        );
        
        $this->add_control(
            'amounts',
            array(
                'label' => 'Preset Amounts',
                'type' => \Elementor\Controls_Manager::TEXT,
                'default' => '25,50,75,100,125',
                'condition' => array('gift_card_id' => '0')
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
            'primary_color',
            array(
                'label' => 'Primary Color',
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#4a90e2',
                'selectors' => array(
                    '{{WRAPPER}} .gcs-btn-primary' => 'background-color: {{VALUE}}; border-color: {{VALUE}}',
                    '{{WRAPPER}} .gcs-step.active .gcs-step-icon' => 'background-color: {{VALUE}}; border-color: {{VALUE}}',
                    '{{WRAPPER}} .gcs-amount-btn.active' => 'background-color: {{VALUE}}; border-color: {{VALUE}}; color: #fff',
                    '{{WRAPPER}} .gcs-delivery-option.active' => 'border-color: {{VALUE}}; background-color: #f0f7ff',
                ),
            )
        );
        
        $this->add_control(
            'container_background',
            array(
                'label' => 'Container Background',
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#ffffff',
                'selectors' => array(
                    '{{WRAPPER}} .gcs-container' => 'background-color: {{VALUE}}',
                ),
            )
        );
        
        $this->add_responsive_control(
            'container_padding',
            array(
                'label' => 'Container Padding',
                'type' => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => array('px', 'em', '%'),
                'selectors' => array(
                    '{{WRAPPER}} .gcs-container' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ),
            )
        );
        
        $this->add_control(
            'container_border_radius',
            array(
                'label' => 'Border Radius',
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => array('px'),
                'range' => array('px' => array('min' => 0, 'max' => 50)),
                'default' => array('unit' => 'px', 'size' => 24),
                'selectors' => array(
                    '{{WRAPPER}} .gcs-container' => 'border-radius: {{SIZE}}{{UNIT}};',
                ),
            )
        );
        
        $this->end_controls_section();
    }
    
    protected function render() {
        $settings = $this->get_settings_for_display();
        $gift_card_id = intval($settings['gift_card_id']);
        $amounts = sanitize_text_field($settings['amounts']);
        
        $plugin = Gift_Card_System::get_instance();
        
        wp_enqueue_style('gcs-style', GCS_PLUGIN_URL . 'assets/css/style.css', array(), GCS_VERSION);
        wp_enqueue_script('gcs-script', GCS_PLUGIN_URL . 'assets/js/script.js', array('jquery'), GCS_VERSION, true);
        wp_localize_script('gcs-script', 'gcsData', array('ajaxUrl' => admin_url('admin-ajax.php')));
        
        if ($gift_card_id > 0) {
            echo $plugin->render_multi_step_form($gift_card_id);
        } else {
            echo $plugin->render_multi_step_form(0, $amounts);
        }
    }
    
    protected function content_template() {
        ?>
        <div class="elementor-alert elementor-alert-info">
            Gift Card form will appear here. (Preview not available in editor)
        </div>
        <?php
    }
}