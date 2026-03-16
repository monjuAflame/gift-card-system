/* Gift Card System - Multi-Step JavaScript */
jQuery(document).ready(function($) {
    
    let currentStep = 1;
    let orderData = {
        amount: 0,
        quantity: 1,
        deliveryMethod: 'pickup',
        deliveryCost: 0.00,
        pickupDay: '',
        pickupTime: '',
        giftFor: '',
        giftFrom: ''
    };
    
    // --- STEP 1: ORDER ---
    
    // Amount Button Selection
    $('.gcs-amount-btn').on('click', function() {
        $('.gcs-amount-btn').removeClass('active');
        $(this).addClass('active');
        
        const amount = $(this).data('amount');
        
        if (amount === 'other') {
            $('#gcs-custom-amount').slideDown();
            // Disable next button until valid amount is entered
            $('.gcs-next-btn').prop('disabled', true);
        } else {
            $('#gcs-custom-amount').slideUp();
            // ParseFloat to ensure we save a number, not a string
            orderData.amount = parseFloat(amount);
            $('.gcs-next-btn').prop('disabled', false);
        }
        
        updateStep1Summary();
    });
    
    // Custom Amount Input Listener
    $('#gcs-custom-input').on('input', function() {
        const value = parseFloat($(this).val());
        if (value >= 10) {
            orderData.amount = value;
            $('.gcs-next-btn').prop('disabled', false);
        } else {
            $('.gcs-next-btn').prop('disabled', true);
        }
        updateStep1Summary();
    });
    
    // Quantity Plus Button
    $('#gcs-qty-plus').on('click', function() {
        const current = parseInt($('#gcs-quantity').val());
        if (current < 10) {
            $('#gcs-quantity').val(current + 1);
            orderData.quantity = current + 1;
            updateStep1Summary();
        }
    });
    
    // Quantity Minus Button
    $('#gcs-qty-minus').on('click', function() {
        const current = parseInt($('#gcs-quantity').val());
        if (current > 1) {
            $('#gcs-quantity').val(current - 1);
            orderData.quantity = current - 1;
            updateStep1Summary();
        }
    });
    
    // Update Step 1 Summary (Voucher x Qty)
    function updateStep1Summary() {
        // Calculate subtotal safely
        const subtotal = orderData.amount * orderData.quantity;
        
        // Format for display (e.g. 25.00 -> "25,00")
        const formattedAmount = orderData.amount.toFixed(2).replace('.', ',');
        const formattedTotal = subtotal.toFixed(2).replace('.', ',');
        
        $('#gcs-voucher-amount').text('€ ' + formattedAmount);
        $('#gcs-step1-total').text('€ ' + formattedTotal);
    }
    
    // --- STEP 2: DELIVERY ---
    
    // Delivery Option Selection
    $('.gcs-delivery-option').on('click', function() {
        $('.gcs-delivery-option').removeClass('active');
        $(this).addClass('active');
        
        const delivery = $(this).data('delivery');
        orderData.deliveryMethod = delivery;
        
        // Set Delivery Cost strictly as Float
        if (delivery === 'post') {
            orderData.deliveryCost = 2.95;
        } else {
            orderData.deliveryCost = 0.00;
        }

        // Toggle Conditional Pickup Fields
        if (delivery === 'pickup') {
            $('#gcs-pickup-details').slideDown();
        } else {
            $('#gcs-pickup-details').slideUp();
            // Clear data if switching away from pickup to avoid validation errors
            orderData.pickupDay = '';
            orderData.pickupTime = '';
            $('#pickup_day').val('');
            $('#pickup_time').val('');
        }
    });

setTimeout(function() {
        const dateField = document.getElementById('pickup_day');
        if (dateField) {
            // 0 = Sunday, 1 = Monday, 2 = Tuesday
            // We set min to Wednesday (3)
            dateField.setAttribute('min', '2024-01-03'); // This is a placeholder, see below
            
            // Add an event listener to validate the day every time it changes
            dateField.addEventListener('input', function(e) {
                const date = new Date(this.value);
                const day = date.getDay(); // Returns 0-6 (Sun-Sat)
                
                // Check if Monday (1) or Tuesday (2)
                if (day === 1 || day === 2) {
                    alert('Sorry, we are closed on Mondays and Tuesdays. Please choose another day.');
                    this.value = ''; // Clear the invalid date
                }
            });
            
            // Set Minimum Date to Tomorrow (as per existing logic)
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            
            // Helper to find next valid day (Wed-Sun)
            function findNextValidDay(dateObj) {
                let day = dateObj.getDay();
                if (day === 1 || day === 2) { // Mon or Tue
                    dateObj.setDate(dateObj.getDate() + (3 - day)); // Jump to Wed
                    // Recursively check just in case
                    return findNextValidDay(dateObj);
                }
                return dateObj;
            }

            const validDate = findNextValidDay(tomorrow);
            const minDate = validDate.toISOString().split('T')[0];
            
            // Update the HTML min attribute
            $('#pickup_day').attr('min', minDate);
            
            // Additional constraint for standard desktop calendars (Firefox/Chrome)
            // This sets the default view in the calendar to skip Mon/Tue
            dateField.setAttribute('min', minDate);
        }
    }, 500);
    
    // --- STEP 3: PERSONALIZATION ---
    
    // Live update of object variables
    $('#gift_for').on('input', function() {
        orderData.giftFor = $(this).val().trim();
    });
    
    $('#gift_from').on('input', function() {
        orderData.giftFrom = $(this).val().trim();
    });
    
    // Invoice Details Toggle
    $('#gcs-invoice-check').on('change', function() {
        if ($(this).is(':checked')) {
            $('#gcs-invoice-details').slideDown();
        } else {
            $('#gcs-invoice-details').slideUp();
        }
    });
    
    // --- NAVIGATION LOGIC ---
    
    $('.gcs-next-btn').on('click', function() {
        if (validateStep(currentStep)) {
            if (currentStep < 4) {
                goToStep(currentStep + 1);
            }
        }
    });
    
    $('.gcs-prev-btn').on('click', function() {
        if (currentStep > 1) {
            goToStep(currentStep - 1);
        }
    });
    
    // Validation Function
    function validateStep(step) {
        let isValid = true;

        if (step === 1) {
            if (isNaN(orderData.amount) || orderData.amount <= 0) {
                alert('Please select a valid gift card amount.');
                isValid = false;
            }
        }
        
        if (step === 2) {
            if (orderData.deliveryMethod === 'pickup') {
                const pickupDay = $('#pickup_day').val();
                const pickupTime = $('#pickup_time').val();
                
                if (!pickupDay || !pickupTime) {
                    alert('Please select preferred pickup day and time.');
                    isValid = false;
                } else {
                    orderData.pickupDay = pickupDay;
                    orderData.pickupTime = pickupTime;
                }
            }
        }
        
        if (step === 3) {
            const giftFor = $('#gift_for').val().trim();
            const giftFrom = $('#gift_from').val().trim();
            
            if (!giftFor || !giftFrom) {
                alert('Please provide gift details (For/From).');
                isValid = false;
            }
        }
        
        return isValid;
    }
    
    // Go To Step Function
    function goToStep(step) {
        // Update visual steps
        $('.gcs-form-step[data-step="' + currentStep + '"]').removeClass('active');
        $('.gcs-step[data-step="' + currentStep + '"]').removeClass('active').addClass('completed');
        
        // Show new step
        currentStep = step;
        $('.gcs-form-step[data-step="' + currentStep + '"]').addClass('active');
        $('.gcs-step[data-step="' + currentStep + '"]').addClass('active');
        
        // If reaching Step 4 (Checkout), calculate totals
        if (currentStep === 4) {
            updateCheckoutSummary();
        }
        
        // Smooth scroll to top of form
        $('.gcs-container').get(0).scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    
    // --- STEP 4: CHECKOUT ---
    
    function updateCheckoutSummary() {
        const subtotal = orderData.amount * orderData.quantity;
        const total = subtotal + orderData.deliveryCost;
        
        $('#checkout-qty').text(orderData.quantity);
        $('#checkout-amount').text('€ ' + subtotal.toFixed(2).replace('.', ','));
        
        // Delivery Info
        if (orderData.deliveryMethod === 'pickup') {
            $('#checkout-delivery-label').text('Afhalen in atelier');
            $('#checkout-delivery').text('€ 0,00');
        } else {
            $('#checkout-delivery-label').text('Verzenden per post');
            $('#checkout-delivery').text('€ ' + orderData.deliveryCost.toFixed(2).replace('.', ','));
        }
        
        $('#checkout-total').text('€ ' + total.toFixed(2).replace('.', ','));
    }
    
    // --- SUBMIT ORDER ---
    
    $('#gcs-submit-order').on('click', function() {
        const $btn = $(this);
        
        // 1. Validate Contact Details
        const email = $('#customer_email').val().trim();
        const phone = $('#customer_phone').val().trim();
        
        if (!email || !phone) {
            alert('Please provide your contact email and phone number.');
            return;
        }
        
        if (!email.includes('@') || !email.includes('.')) {
            alert('Please enter a valid email address.');
            return;
        }

        // 2. Lock Button
        $btn.prop('disabled', true).text('Processing...');
        
        // 3. Calculate Final Total (Float)
        const subtotal = orderData.amount * orderData.quantity;
        const total = subtotal + orderData.deliveryCost;
        
        // 4. Prepare Form Data (FIXED VARIABLE MAPPING)
        const formData = {
            action: 'gcs_submit_order',
            nonce: $('#gcs-nonce').val(),
            gift_card_id: $('#gcs-post-id').val() || 0,
            amount: orderData.amount,
            quantity: orderData.quantity,
            delivery_method: orderData.deliveryMethod,
            delivery_cost: orderData.deliveryCost,
            pickup_day: orderData.pickupDay || '',
            pickup_time: orderData.pickupTime || '',
            gift_for: $('#gift_for').val(),
            gift_from: $('#gift_from').val(),
            email: email,
            phone: phone,
            invoice_requested: $('#gcs-invoice-check').is(':checked') ? 1 : 0,
            invoice_name: $('#invoice_name').val(),
            invoice_company: $('#invoice_company').val(),
            invoice_vat: $('#invoice_vat').val(),
            invoice_address: $('#invoice_address').val(),
            invoice_postcode: $('#invoice_postcode').val(), // ADDED
            invoice_city: $('#invoice_city').val(),         // ADDED
            total_amount: total
        };
        
        // 5. AJAX Request
        $.ajax({
            url: gcsData.ajaxUrl,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    $('#gcs-order-number').text(response.data.order_number);
                    
                    // Handle Invoice Link
                    const invoiceMsg = $('#gcs-invoice-msg');
                    if (response.data.invoice_url) {
                        invoiceMsg.html('<a href="' + response.data.invoice_url + '" target="_blank" class="gcs-invoice-link" style="color: #FCBC5B; font-weight:bold; text-decoration:none; border-bottom: 1px solid #FCBC5B;">Download Invoice</a>');
                    } else {
                        invoiceMsg.text('');
                    }

                    $('.gcs-form-step').hide();
                    $('.gcs-steps').hide();
                    $('.gcs-success-screen').fadeIn();
                } else {
                    // ... (existing error handling)
                    let errorMsg = response.data.message;
                    if (response.data.debug && response.data.debug !== '') {
                        console.error('GCS Database Error:', response.data.debug);
                        errorMsg += "\n\nDatabase Error: " + response.data.debug;
                    } else {
                        errorMsg += "\nUnknown database issue.";
                    }
                    alert('Error: ' + errorMsg);
                    $btn.prop('disabled', false).text('PLACE ORDER ✓');
                }
            },
            error: function(xhr, status, error) {
                // Connection/PHP Error
                console.error('GCS AJAX Error:', xhr.responseText);
                alert('Connection error. Please try again.');
                $btn.prop('disabled', false).text('PLACE ORDER ✓');
            }
        });
    });
    
    // --- UTILITIES ---
    
    // Set minimum date for pickup (tomorrow)
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    const minDate = tomorrow.toISOString().split('T')[0];
    $('#pickup_day').attr('min', minDate);
    
});