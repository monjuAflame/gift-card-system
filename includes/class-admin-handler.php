<?php
/**
 * Admin Handler Class
 * File: includes/class-admin-handler.php
 */

if (!defined('ABSPATH')) {
    exit;
}

class GCS_Admin_Handler {
    
    public function __construct() {
        // Add admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Add custom columns
        add_filter('manage_gift_card_posts_columns', array($this, 'add_columns'));
        add_action('manage_gift_card_posts_custom_column', array($this, 'render_columns'), 10, 2);
    }
    
    public function add_admin_menu() {
        add_submenu_page(
            'edit.php?post_type=gift_card',
            'Orders',
            'Orders',
            'manage_options',
            'gift-card-orders',
            array($this, 'render_orders_page')
        );
    }
    
    public function add_columns($columns) {
        $new_columns = array();
        $new_columns['cb'] = $columns['cb'];
        $new_columns['title'] = $columns['title'];
        $new_columns['min_price'] = 'Min Price';
        $new_columns['image'] = 'Image';
        $new_columns['date'] = $columns['date'];
        
        return $new_columns;
    }
    
    public function render_columns($column, $post_id) {
        switch ($column) {
            case 'min_price':
                $min_price = get_post_meta($post_id, '_gift_card_min_price', true);
                echo $min_price ? '€' . number_format($min_price, 2) : '-';
                break;
                
            case 'image':
                if (has_post_thumbnail($post_id)) {
                    echo get_the_post_thumbnail($post_id, array(50, 50));
                } else {
                    echo '-';
                }
                break;
        }
    }
    
    public function render_orders_page() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'gift_card_orders';
        
        // Handle order status updates
        if (isset($_POST['update_status']) && isset($_POST['order_id'])) {
            check_admin_referer('gcs_update_status');
            
            $order_id = intval($_POST['order_id']);
            $status = sanitize_text_field($_POST['status']);
            
            $wpdb->update(
                $table_name,
                array('status' => $status),
                array('id' => $order_id),
                array('%s'),
                array('%d')
            );
            
            echo '<div class="notice notice-success"><p>Order status updated successfully!</p></div>';
        }
        
        // Get orders
        $orders = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC");
        
        ?>
        <div class="wrap">
            <h1>Gift Card Orders</h1>
            
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Gift Card</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Total</th>
                        <th>Delivery</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="9">No orders found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><strong>#<?php echo $order->id; ?></strong></td>
                                <td><?php echo get_the_title($order->gift_card_id); ?></td>
                                <td>
                                    <?php echo esc_html($order->customer_name); ?><br>
                                    <small><?php echo esc_html($order->customer_email); ?></small>
                                </td>
                                <td>€<?php echo number_format($order->price, 2); ?></td>
                                <td><strong>€<?php echo number_format($order->total_price, 2); ?></strong></td>
                                <td>
                                    <?php if ($order->delivery_option === 'pickup'): ?>
                                        Pickup<br>
                                        <small><?php echo esc_html($order->pickup_day); ?> <?php echo esc_html($order->pickup_time); ?></small>
                                    <?php else: ?>
                                        Shipping
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="gcs-status-badge gcs-status-<?php echo esc_attr($order->status); ?>">
                                        <?php echo ucfirst($order->status); ?>
                                    </span>
                                </td>
                                <td><?php echo date('Y-m-d H:i', strtotime($order->created_at)); ?></td>
                                <td>
                                    <button type="button" class="button button-small" 
                                            onclick="gcsViewOrder(<?php echo $order->id; ?>)">
                                        View
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Order Detail Modal -->
        <div id="gcs-order-modal" class="gcs-modal" style="display: none;">
            <div class="gcs-modal-content">
                <span class="gcs-modal-close">&times;</span>
                <div id="gcs-order-details"></div>
            </div>
        </div>
        
        <script>
        function gcsViewOrder(orderId) {
            // In a real implementation, this would use AJAX to load order details
            alert('Order details for order #' + orderId);
        }
        
        jQuery(document).ready(function($) {
            $('.gcs-modal-close').on('click', function() {
                $('#gcs-order-modal').hide();
            });
        });
        </script>
        
        <style>
        .gcs-status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: 600;
        }
        .gcs-status-pending {
            background: #fef3cd;
            color: #856404;
        }
        .gcs-status-completed {
            background: #d4edda;
            color: #155724;
        }
        .gcs-status-cancelled {
            background: #f8d7da;
            color: #721c24;
        }
        .gcs-modal {
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.4);
        }
        .gcs-modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 20px;
            border: 1px solid #888;
            width: 80%;
            max-width: 800px;
            border-radius: 5px;
        }
        .gcs-modal-close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .gcs-modal-close:hover {
            color: #000;
        }
        </style>
        <?php
    }
}