$(document).ready(function() {
    // Enable Bootstrap tooltips
    $('[data-bs-toggle="tooltip"]').tooltip();
    
    // Enable Bootstrap popovers
    $('[data-bs-toggle="popover"]').popover();
    
    // Confirm before deletion
    $('.delete-btn').click(function(e) {
        if (!confirm('Are you sure you want to delete this item?')) {
            e.preventDefault();
        }
    });
    
    // Form validation
    $('form.needs-validation').on('submit', function(e) {
        if (this.checkValidity() === false) {
            e.preventDefault();
            e.stopPropagation();
        }
        $(this).addClass('was-validated');
    });
    
    // Auto-calculate due date
    $('#issue_date').on('change', function() {
        if ($(this).val() && $('#borrowing_period').val()) {
            var issueDate = new Date($(this).val());
            var period = parseInt($('#borrowing_period').val());
            issueDate.setDate(issueDate.getDate() + period);
            
            var dueDate = issueDate.toISOString().split('T')[0];
            $('#due_date').val(dueDate);
        }
    });
    
    // Auto-calculate fine amount
    $('#return_date, #due_date').on('change', function() {
        var returnDate = new Date($('#return_date').val());
        var dueDate = new Date($('#due_date').val());
        
        if (returnDate && dueDate && returnDate > dueDate) {
            var diffTime = Math.abs(returnDate - dueDate);
            var diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
            var dailyRate = parseFloat($('#daily_fine_rate').val());
            var fineAmount = diffDays * dailyRate;
            
            $('#fine_amount').val(fineAmount.toFixed(2));
        } else {
            $('#fine_amount').val('0.00');
        }
    });
    
    // Print page
    $('.print-btn').click(function() {
        window.print();
    });
    
    // Initialize DataTables if present
    if ($.fn.DataTable) {
        $('.data-table').DataTable({
            responsive: true,
            dom: '<"top"lf>rt<"bottom"ip>',
            language: {
                search: "_INPUT_",
                searchPlaceholder: "Search...",
            }
        });
    }
});