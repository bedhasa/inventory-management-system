document.addEventListener('DOMContentLoaded', function() {
    // 1. Handle sidebar toggle
    var sidebarToggle = document.getElementById('sidebarToggle');
    var wrapper = document.getElementById('wrapper');

    if (sidebarToggle && wrapper) {
        // We'll use a listener to toggle the 'toggled' class on the #wrapper element
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            wrapper.classList.toggle('toggled');
        });
    }

    // This code handles showing the sidebar by default on large screens
    // and hides it on small screens.
    if (window.innerWidth >= 768) {
        wrapper.classList.remove('toggled');
    } else {
        wrapper.classList.add('toggled');
    }

    // Rest of the JavaScript for data and charts remains the same
    // (copy and paste from the previous response)

    // ... (All the code for populating data and drawing charts) ...
    // 2. Simulated Data (replace with API calls later)
    const dashboardData = {
        inventoryValue: 489721.50,
        stockOnHand: 15890,
        creditCustomers: 35,
        regularCustomers: 215,
        unpaidCredits: [
            { customer: "ABC Retail Co.", amount: 1500.75 },
            { customer: "XYZ Distributors", amount: 4500.00 },
            { customer: "Jane's Corner Store", amount: 250.50 },
            { customer: "The Local Market", amount: 890.25 },
            { customer: "Wholesale Central", amount: 3200.00 },
        ],
        inventoryByCategory: {
            'Electronics': 250000,
            'Household': 120000,
            'Tools': 80000,
            'Food & Beverages': 39721.50
        },
        monthlySales: [
            { month: 'Jan', sales: 12000 },
            { month: 'Feb', sales: 19000 },
            { month: 'Mar', sales: 30000 },
            { month: 'Apr', sales: 25000 },
            { month: 'May', sales: 35000 },
        ],
        topProducts: [
            { product: 'Product A', sales: 1500 },
            { product: 'Product B', sales: 1200 },
            { product: 'Product C', sales: 950 },
            { product: 'Product D', sales: 800 },
            { product: 'Product E', sales: 750 }
        ]
    };

    // 3. Update the main KPI cards
    document.getElementById('inventoryValue').innerText = formatCurrency(dashboardData.inventoryValue);
    document.getElementById('stockOnHand').innerText = formatNumber(dashboardData.stockOnHand);
    document.getElementById('creditCustomers').innerText = formatNumber(dashboardData.creditCustomers);
    document.getElementById('regularCustomers').innerText = formatNumber(dashboardData.regularCustomers);

    // 4. Populate the Unpaid Credits Table
    const tableBody = document.getElementById('unpaidCreditsTableBody');
    let totalDue = 0;
    dashboardData.unpaidCredits.forEach((item, index) => {
        const row = document.createElement('tr');
        row.innerHTML = `
            <th scope="row">${index + 1}</th>
            <td>${item.customer}</td>
            <td class="text-end">${formatCurrency(item.amount)}</td>
        `;
        tableBody.appendChild(row);
        totalDue += item.amount;
    });
    document.getElementById('totalCreditDue').innerText = formatCurrency(totalDue);


    // 5. Draw the Charts (using Chart.js)

    const pieCtx = document.getElementById('inventoryPieChart').getContext('2d');
    new Chart(pieCtx, {
        type: 'pie',
        data: {
            labels: Object.keys(dashboardData.inventoryByCategory),
            datasets: [{
                data: Object.values(dashboardData.inventoryByCategory),
                backgroundColor: ['#007bff', '#28a745', '#ffc107', '#dc3545']
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'bottom' },
                title: { display: false }
            }
        }
    });

    const salesCtx = document.getElementById('salesBarChart').getContext('2d');
    new Chart(salesCtx, {
        type: 'bar',
        data: {
            labels: dashboardData.monthlySales.map(item => item.month),
            datasets: [{
                label: 'Monthly Sales',
                data: dashboardData.monthlySales.map(item => item.sales),
                backgroundColor: '#007bff',
            }]
        },
        options: {
            responsive: true,
            scales: {
                y: { beginAtZero: true }
            }
        }
    });

    const topProductsCtx = document.getElementById('topProductsBarChart').getContext('2d');
    new Chart(topProductsCtx, {
        type: 'bar',
        data: {
            labels: dashboardData.topProducts.map(item => item.product),
            datasets: [{
                label: 'Sales',
                data: dashboardData.topProducts.map(item => item.sales),
                backgroundColor: '#28a745',
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            scales: {
                x: { beginAtZero: true }
            }
        }
    });


    // Helper functions (same as before)
    function formatCurrency(amount) {
        return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(amount);
    }
    function formatNumber(num) {
        return new Intl.NumberFormat('en-US').format(num);
    }

});

document.addEventListener('DOMContentLoaded', function() {
    // 1. Handle sidebar toggle (re-used from previous step)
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

    // Check if we are on the item list page
    const itemCardsContainer = document.getElementById('item-cards-container');
    if (itemCardsContainer) {
        // 2. Simulated Item List Data
        const items = [
            { name: "Product A", quantity: 1500, updated: "2025-08-01", location: "Warehouse A-1", status: "In Stock" },
            { name: "Product B", quantity: 35, updated: "2025-07-28", location: "Warehouse A-2", status: "Low Stock" },
            { name: "Product C", quantity: 875, updated: "2025-08-02", location: "Warehouse B-1", status: "In Stock" },
            { name: "Product D", quantity: 120, updated: "2025-08-01", location: "Warehouse A-3", status: "In Stock" },
            { name: "Product E", quantity: 10, updated: "2025-08-03", location: "Warehouse C-1", status: "Low Stock" },
            { name: "Product F", quantity: 450, updated: "2025-07-30", location: "Warehouse B-2", status: "In Stock" },
            { name: "Product G", quantity: 99, updated: "2025-08-02", location: "Warehouse A-1", status: "In Stock" },
            { name: "Product H", quantity: 8, updated: "2025-08-04", location: "Warehouse C-2", status: "Low Stock" },
            { name: "Product I", quantity: 600, updated: "2025-08-03", location: "Warehouse B-3", status: "In Stock" }
        ];

        // 3. Render the item cards
        renderItemCards(items, itemCardsContainer);
    }
    
    // Helper function to render the cards
    function renderItemCards(items, container) {
        container.innerHTML = ''; // Clear container first
        items.forEach(item => {
            const firstLetter = item.name.charAt(0).toUpperCase();
            const statusClass = item.status === "In Stock" ? "badge-in-stock" : "badge-low-stock";
            const iconColor = item.status === "In Stock" ? "bg-primary" : "bg-warning";
            
            const cardHtml = `
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <div class="card item-card p-3">
                        <div class="item-card-header">
                            <div class="d-flex align-items-center">
                                <div class="item-icon-circle ${iconColor}">
                                    ${firstLetter}
                                </div>
                                <h5 class="item-name">${item.name}</h5>
                            </div>
                            <span class="badge ${statusClass}">${item.status}</span>
                        </div>
                        <div class="item-details">
                            <div class="detail-item">
                                <i class="fas fa-boxes"></i>
                                <span>Quantity: ${item.quantity}</span>
                            </div>
                            <div class="detail-item">
                                <i class="fas fa-calendar-alt"></i>
                                <span>Updated: ${item.updated}</span>
                            </div>
                            <div class="detail-item">
                                <i class="fas fa-warehouse"></i>
                                <span>Location: ${item.location}</span>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML('beforeend', cardHtml);
        });
    }

    // --- (The rest of your dashboard-related JavaScript can go here) ---
    // If you want to keep all JS in one file, just put the dashboard logic
    // inside its own conditional check, e.g., if (document.getElementById('inventoryValue')) { ... }
    
});