document.addEventListener('DOMContentLoaded', function() {
    // 1. Sidebar Toggle Logic (reused for consistency)
    var sidebarToggle = document.getElementById('sidebarToggle');
    var wrapper = document.getElementById('wrapper');
    if (sidebarToggle && wrapper) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            wrapper.classList.toggle('toggled');
        });
    }

    if (window.innerWidth >= 768) {
        wrapper.classList.remove('toggled');
    } else {
        wrapper.classList.add('toggled');
    }

    // 2. Simulated Data (replace with API calls later)
    const customers = [
        { name: "ABC Retail Co.", phone: "123-456-7890", creditDate: "2025-07-20", deadline: "2025-08-20", amountDue: 1500.75 },
        { name: "Jane's Corner Store", phone: "987-654-3210", creditDate: "2025-07-15", deadline: "2025-08-15", amountDue: 250.50 },
        { name: "The Local Market", phone: "555-123-4567", creditDate: "2025-08-01", deadline: "2025-09-01", amountDue: 890.25 },
        { name: "Overdue Customer", phone: "444-444-4444", creditDate: "2025-07-01", deadline: "2025-08-01", amountDue: 500.00 },
    ];
    
    const suppliers = [
        { name: "Global Suppliers Ltd.", phone: "111-222-3333", lastPurchase: "2025-07-10", amountOwed: 2500.00 },
        { name: "Prime Goods Inc.", phone: "444-555-6666", lastPurchase: "2025-08-05", amountOwed: 0.00 },
        { name: "East Coast Imports", phone: "777-888-9999", lastPurchase: "2025-07-25", amountOwed: 1500.00 },
    ];
    
    const paymentHistory = [
        { name: "ABC Retail Co.", type: "Payment", amount: 150.00, date: "2025-08-05", method: "Cash" },
        { name: "Jane's Corner Store", type: "Payment", amount: 250.50, date: "2025-08-14", method: "Card" },
    ];
    
    const purchaseHistory = [
        { name: "Global Suppliers Ltd.", type: "Purchase", amount: 1000.00, date: "2025-08-01", method: "Bank Transfer" },
        { name: "Prime Goods Inc.", type: "Purchase", amount: 500.00, date: "2025-08-05", method: "Card" },
    ];

    // 3. Populate Datalists for Customer & Supplier
    const customerDatalist = document.getElementById('customerList');
    customers.forEach(customer => {
        const option = document.createElement('option');
        option.value = customer.name;
        customerDatalist.appendChild(option);
    });

    const supplierDatalist = document.getElementById('supplierList');
    suppliers.forEach(supplier => {
        const option = document.createElement('option');
        option.value = supplier.name;
        supplierDatalist.appendChild(option);
    });

    // 4. Handle Customer/Supplier Selection
    document.querySelector('#payments input[type="text"]').addEventListener('change', function(e) {
        const customerName = e.target.value;
        const customer = customers.find(c => c.name === customerName);
        const detailsCard = document.getElementById('customerDetailsCard');
        if (customer) {
            const today = new Date();
            const deadline = new Date(customer.deadline);
            const isOverdue = today > deadline;

            document.getElementById('customerNameDisplay').innerText = customer.name;
            document.getElementById('customerPhoneDisplay').innerText = customer.phone;
            document.getElementById('creditDateDisplay').innerText = customer.creditDate;
            document.getElementById('deadlineDisplay').innerText = customer.deadline;
            document.getElementById('amountDueDisplay').innerText = formatCurrency(customer.amountDue);

            if (isOverdue) {
                document.getElementById('deadlineAlert').classList.remove('d-none');
            } else {
                document.getElementById('deadlineAlert').classList.add('d-none');
            }
            detailsCard.classList.remove('d-none');
        } else {
            detailsCard.classList.add('d-none');
        }
    });

    document.querySelector('#purchases input[type="text"]').addEventListener('change', function(e) {
        const supplierName = e.target.value;
        const supplier = suppliers.find(s => s.name === supplierName);
        const detailsCard = document.getElementById('supplierDetailsCard');
        if (supplier) {
            document.getElementById('supplierNameDisplay').innerText = supplier.name;
            document.getElementById('supplierPhoneDisplay').innerText = supplier.phone;
            document.getElementById('lastPurchaseDateDisplay').innerText = supplier.lastPurchase;
            document.getElementById('amountOwedDisplay').innerText = formatCurrency(supplier.amountOwed);
            detailsCard.classList.remove('d-none');
        } else {
            detailsCard.classList.add('d-none');
        }
    });
    
    // 5. Handle History Tab
    const paymentsHistoryBtn = document.getElementById('showPaymentsHistory');
    const purchasesHistoryBtn = document.getElementById('showPurchasesHistory');
    const historyTable = document.getElementById('historyTable');

    function renderHistoryTable(data, type) {
        const tableHeader = historyTable.querySelector('thead');
        const tableBody = historyTable.querySelector('tbody');
        tableBody.innerHTML = '';

        if (type === 'Payments') {
            tableHeader.innerHTML = `
                <tr>
                    <th>Customer Name</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Method</th>
                </tr>
            `;
            data.forEach(item => {
                tableBody.innerHTML += `
                    <tr>
                        <td>${item.name}</td>
                        <td>${item.date}</td>
                        <td>${formatCurrency(item.amount)}</td>
                        <td>${item.method}</td>
                    </tr>
                `;
            });
        } else {
            tableHeader.innerHTML = `
                <tr>
                    <th>Supplier Name</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Method</th>
                </tr>
            `;
            data.forEach(item => {
                tableBody.innerHTML += `
                    <tr>
                        <td>${item.name}</td>
                        <td>${item.date}</td>
                        <td>${formatCurrency(item.amount)}</td>
                        <td>${item.method}</td>
                    </tr>
                `;
            });
        }
    }

    // Initial render for history table
    renderHistoryTable(paymentHistory, 'Payments');

    paymentsHistoryBtn.addEventListener('click', () => {
        paymentsHistoryBtn.classList.add('active');
        purchasesHistoryBtn.classList.remove('active');
        renderHistoryTable(paymentHistory, 'Payments');
    });

    purchasesHistoryBtn.addEventListener('click', () => {
        purchasesHistoryBtn.classList.add('active');
        paymentsHistoryBtn.classList.remove('active');
        renderHistoryTable(purchaseHistory, 'Purchases');
    });

    // 6. Form Submission (simulated)
    document.getElementById('paymentForm').addEventListener('submit', function(e) {
        e.preventDefault();
        // In a real app, you would send this data to your backend
        alert('Payment recorded successfully!');
        this.reset();
    });

    document.getElementById('purchaseForm').addEventListener('submit', function(e) {
        e.preventDefault();
        alert('Purchase recorded successfully!');
        this.reset();
    });

    // Helper function (reused from previous files)
    function formatCurrency(amount) {
        return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(amount);
    }
});