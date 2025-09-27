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

    // 2. Simulated Customer Data (replace with API calls later)
    let customers = [
        { id: 1, name: "ABC Retail Co.", email: "abc@example.com", phone: "123-456-7890", address: "123 Main St", credit: 1500.75 },
        { id: 2, name: "Jane's Corner Store", email: "jane@example.com", phone: "987-654-3210", address: "456 Oak Ave", credit: 250.50 },
        { id: 3, name: "The Local Market", email: "local@example.com", phone: "555-123-4567", address: "789 Pine Ln", credit: 890.25 },
        { id: 4, name: "Wholesale Central", email: "central@example.com", phone: "444-444-4444", address: "101 Maple Rd", credit: 3200.00 },
    ];

    const customerTableBody = document.getElementById('customerTableBody');
    const customerModal = new bootstrap.Modal(document.getElementById('customerModal'));
    const customerForm = document.getElementById('customerForm');
    const modalLabel = document.getElementById('customerModalLabel');
    const submitBtn = document.getElementById('submitCustomerBtn');
    const customerSearchInput = document.getElementById('customerSearchInput');

    // 3. Render the customer table
    function renderTable(customerList) {
        customerTableBody.innerHTML = ''; // Clear table before rendering
        customerList.forEach((customer, index) => {
            const row = document.createElement('tr');
            row.innerHTML = `
                <th scope="row">${index + 1}</th>
                <td>${customer.name}</td>
                <td>${customer.email}</td>
                <td>${customer.phone || 'N/A'}</td>
                <td>${customer.address || 'N/A'}</td>
                <td>${formatCurrency(customer.credit)}</td>
                <td>
                    <button class="btn btn-sm btn-warning edit-btn" data-id="${customer.id}" data-bs-toggle="modal" data-bs-target="#customerModal"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-sm btn-danger delete-btn" data-id="${customer.id}"><i class="fas fa-trash"></i></button>
                </td>
            `;
            customerTableBody.appendChild(row);
        });

        // Add event listeners for edit and delete buttons after rendering
        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', handleEdit);
        });
        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', handleDelete);
        });
    }

    // 4. Handle Add/Edit Form
    function openModal(customer = null) {
        customerForm.reset();
        document.getElementById('customerId').value = '';
        if (customer) {
            modalLabel.innerText = 'Edit Customer';
            submitBtn.innerText = 'Save Changes';
            document.getElementById('customerId').value = customer.id;
            document.getElementById('customerName').value = customer.name;
            document.getElementById('customerEmail').value = customer.email;
            document.getElementById('customerPhone').value = customer.phone;
            document.getElementById('customerAddress').value = customer.address;
            document.getElementById('customerCredit').value = customer.credit;
        } else {
            modalLabel.innerText = 'Add New Customer';
            submitBtn.innerText = 'Add Customer';
        }
    }

    document.getElementById('addNewCustomerBtn').addEventListener('click', () => openModal());

    function handleEdit(e) {
        const customerId = parseInt(e.currentTarget.dataset.id);
        const customer = customers.find(c => c.id === customerId);
        openModal(customer);
    }

    function handleDelete(e) {
        const customerId = parseInt(e.currentTarget.dataset.id);
        if (confirm('Are you sure you want to delete this customer?')) {
            customers = customers.filter(c => c.id !== customerId);
            renderTable(customers);
        }
    }

    customerForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const customerId = document.getElementById('customerId').value;
        const newCustomer = {
            name: document.getElementById('customerName').value,
            email: document.getElementById('customerEmail').value,
            phone: document.getElementById('customerPhone').value,
            address: document.getElementById('customerAddress').value,
            credit: parseFloat(document.getElementById('customerCredit').value),
        };

        if (customerId) {
            // Edit existing customer
            const index = customers.findIndex(c => c.id === parseInt(customerId));
            customers[index] = { ...customers[index], ...newCustomer };
        } else {
            // Add new customer
            newCustomer.id = customers.length ? Math.max(...customers.map(c => c.id)) + 1 : 1;
            customers.push(newCustomer);
        }

        renderTable(customers);
        customerModal.hide();
    });

    // 5. Search functionality
    customerSearchInput.addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase();
        const filteredCustomers = customers.filter(customer => 
            customer.name.toLowerCase().includes(searchTerm) ||
            customer.email.toLowerCase().includes(searchTerm)
        );
        renderTable(filteredCustomers);
    });

    // Initial render
    renderTable(customers);

    // Helper function (reused from previous files)
    function formatCurrency(amount) {
        return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(amount);
    }
});