document.addEventListener('DOMContentLoaded', () => {
    // Sidebar toggle
    const sidebarToggle = document.getElementById('sidebarToggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', () => {
            document.getElementById('wrapper').classList.toggle('toggled');
        });
    }
    
    // Function to calculate invoice total
    const calculateTotal = () => {
        const tableBody = document.getElementById('invoiceItemsTableBody');
        let total = 0;
        Array.from(tableBody.rows).forEach(row => {
            total += parseFloat(row.cells[3].textContent);
        });
        document.getElementById('invoiceItemsTotal').textContent = total.toFixed(2);
    };

    // Add item to invoice table
    const addItemBtn = document.getElementById('addItemBtn');
    if (addItemBtn) {
        addItemBtn.addEventListener('click', () => {
            const itemName = document.getElementById('itemName').value;
            const quantity = parseInt(document.getElementById('quantity').value);
            const price = parseFloat(document.getElementById('pricePerItem').value);

            if (itemName && quantity > 0 && price >= 0) {
                const total = (quantity * price).toFixed(2);
                const tableBody = document.getElementById('invoiceItemsTableBody');
                const row = tableBody.insertRow();
                row.innerHTML = `
                    <td>${itemName}</td>
                    <td>${quantity}</td>
                    <td>${price.toFixed(2)}</td>
                    <td>${total}</td>
                    <td><button type="button" class="btn btn-danger btn-sm remove-item-btn"><i class="fas fa-trash"></i></button></td>
                `;
                document.getElementById('mainInvoiceForm').reset();
                document.getElementById('itemName').focus();
                calculateTotal();

                row.querySelector('.remove-item-btn').addEventListener('click', () => {
                    row.remove();
                    calculateTotal();
                });
            } else {
                alert('Please fill out all item details correctly.');
            }
        });
    }

    // Generate Invoice
    const generateInvoiceBtn = document.getElementById('generateInvoiceBtn');
    const invoiceOutput = document.getElementById('invoiceOutput');
    const mainInvoiceFormCard = document.querySelector('#sell .card');

    if (generateInvoiceBtn) {
        generateInvoiceBtn.addEventListener('click', () => {
            const customerName = document.getElementById('customerName').value;
            const invoiceDate = document.getElementById('invoiceDate').value;

            if (!customerName || !invoiceDate) {
                alert('Please fill out customer name and invoice date.');
                return;
            }
            if (document.getElementById('invoiceItemsTableBody').rows.length === 0) {
                alert('Please add at least one item to the invoice.');
                return;
            }

            // Populate the invoice preview
            document.getElementById('invoiceCustomerName').textContent = customerName;
            document.getElementById('invoiceCardDate').textContent = invoiceDate;
            document.getElementById('invoiceDueDate').textContent = new Date(new Date(invoiceDate).getTime() + (30 * 24 * 60 * 60 * 1000)).toISOString().split('T')[0];
            document.getElementById('invoiceTotalDue').textContent = document.getElementById('invoiceItemsTotal').textContent;

            const generatedTableBody = document.getElementById('invoiceGeneratedTableBody');
            generatedTableBody.innerHTML = '';
            Array.from(document.getElementById('invoiceItemsTableBody').rows).forEach(row => {
                const newRow = generatedTableBody.insertRow();
                newRow.innerHTML = `
                    <td>${row.cells[0].textContent}</td>
                    <td class="text-end">${row.cells[1].textContent}</td>
                    <td class="text-end">${row.cells[2].textContent}</td>
                    <td class="text-end">${row.cells[3].textContent}</td>
                `;
            });

            // Show the generated invoice and hide the form
            mainInvoiceFormCard.style.display = 'none';
            invoiceOutput.style.display = 'block';
        });
    }
    
    // Save Invoice to Database
    const saveInvoiceBtn = document.getElementById('saveInvoiceBtn');
    if (saveInvoiceBtn) {
        saveInvoiceBtn.addEventListener('click', () => {
            const customerName = document.getElementById('customerName').value;
            const invoiceDate = document.getElementById('invoiceDate').value;
            const totalAmount = parseFloat(document.getElementById('invoiceItemsTotal').textContent);
            const items = [];
            Array.from(document.getElementById('invoiceItemsTableBody').rows).forEach(row => {
                items.push({
                    name: row.cells[0].textContent,
                    quantity: parseInt(row.cells[1].textContent),
                    price: parseFloat(row.cells[2].textContent),
                    total: parseFloat(row.cells[3].textContent)
                });
            });

            const formData = new FormData();
            formData.append('action', 'saveInvoice');
            formData.append('customer_id', 1); // NOTE: Assuming a single customer or handling selection
            formData.append('customer_name', customerName);
            formData.append('invoice_date', invoiceDate);
            formData.append('total_amount', totalAmount);
            formData.append('items', JSON.stringify(items));

            fetch('invoice.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Invoice saved successfully!');
                    location.reload(); // Reload the page to clear the form and show history
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => console.error('Error:', error));
        });
    }

    // Load Invoice History
    const loadInvoiceHistory = () => {
        const tableBody = document.getElementById('invoiceHistoryTableBody');
        tableBody.innerHTML = '<tr><td colspan="6" class="text-center">Loading...</td></tr>';

        const formData = new FormData();
        formData.append('action', 'getInvoices');

        fetch('invoice.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            tableBody.innerHTML = ''; // Clear loading message
            if (data.success && data.invoices.length > 0) {
                data.invoices.forEach(invoice => {
                    const row = tableBody.insertRow();
                    row.innerHTML = `
                        <td>${invoice.invoice_number}</td>
                        <td>${invoice.customer_name}</td>
                        <td>${invoice.invoice_date}</td>
                        <td>$${invoice.total_amount}</td>
                        <td><span class="badge bg-${invoice.status === 'Paid' ? 'success' : 'warning'}">${invoice.status}</span></td>
                        <td>
                            <button class="btn btn-info btn-sm view-btn" data-id="${invoice.invoice_id}">View</button>
                            <a href="generate_pdf.php?id=${invoice.invoice_id}" class="btn btn-secondary btn-sm" target="_blank">PDF</a>
                        </td>
                    `;
                });
            } else {
                tableBody.innerHTML = '<tr><td colspan="6" class="text-center">No invoices found.</td></tr>';
            }
        })
        .catch(error => {
            console.error('Error:', error);
            tableBody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">Failed to load history.</td></tr>';
        });
    };

    // Handle view button click in history
    document.getElementById('invoiceHistoryTableBody').addEventListener('click', (e) => {
        if (e.target.classList.contains('view-btn')) {
            const invoiceId = e.target.getAttribute('data-id');
            const formData = new FormData();
            formData.append('action', 'getInvoiceDetails');
            formData.append('invoice_id', invoiceId);

            fetch('invoice.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const invoice = data.invoice;
                    const items = data.items;
                    let itemsHtml = items.map(item => `
                        <tr>
                            <td>${item.item_name}</td>
                            <td class="text-end">${item.quantity}</td>
                            <td class="text-end">${parseFloat(item.price_per_item).toFixed(2)}</td>
                            <td class="text-end">${parseFloat(item.total).toFixed(2)}</td>
                        </tr>
                    `).join('');

                    const modalContent = `
                        <div class="invoice-card p-4">
                            <div class="invoice-header d-flex justify-content-between align-items-center mb-4">
                                <div>
                                    <h2 class="fw-bold">${document.getElementById('invoiceCompanyName').textContent}</h2>
                                    <p>${document.getElementById('invoiceCompanyAddress').textContent}</p>
                                </div>
                                <div><img src="${document.getElementById('invoiceCompanyLogo').src}" alt="Logo" style="width: 80px;"></div>
                            </div>
                            <div class="invoice-details mb-4">
                                <h6>Invoice for:</h6>
                                <p class="mb-0"><strong>${invoice.customer_name}</strong></p>
                                <p class="mb-0">${invoice.address}</p>
                                <p class="mb-0"><strong>Invoice No:</strong> ${invoice.invoice_number}</p>
                                <p class="mb-0"><strong>Date:</strong> ${invoice.invoice_date}</p>
                                <p class="mb-0"><strong>Due Date:</strong> ${invoice.due_date}</p>
                            </div>
                            <table class="table table-bordered table-striped mb-0">
                                <thead class="table-dark">
                                    <tr><th>Item Name</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Total</th></tr>
                                </thead>
                                <tbody>
                                    ${itemsHtml}
                                </tbody>
                                <tfoot>
                                    <tr><td colspan="3" class="text-end fw-bold">Total Amount:</td><td class="text-end fw-bold">${parseFloat(invoice.total_amount).toFixed(2)}</td></tr>
                                    <tr><td colspan="3" class="text-end text-success fw-bold">Amount Paid:</td><td class="text-end text-success fw-bold">${parseFloat(data.amount_paid).toFixed(2)}</td></tr>
                                    <tr><td colspan="3" class="text-end text-danger fw-bold">Remaining Due:</td><td class="text-end text-danger fw-bold">${parseFloat(data.remaining_amount).toFixed(2)}</td></tr>
                                </tfoot>
                            </table>
                        </div>
                    `;
                    document.getElementById('invoiceDetailContent').innerHTML = modalContent;
                    new bootstrap.Modal(document.getElementById('invoiceDetailModal')).show();
                } else {
                    alert('Failed to load invoice details.');
                }
            })
            .catch(error => console.error('Error:', error));
        }
    });

    // Handle tab changes
    const tabTriggers = document.querySelectorAll('#invoiceTabs button');
    tabTriggers.forEach(tab => {
        tab.addEventListener('show.bs.tab', (e) => {
            const targetId = e.target.getAttribute('data-bs-target');
            if (targetId === '#invoice-history') {
                loadInvoiceHistory();
            } else if (targetId === '#invoice-settings') {
                // You can add logic here to fetch settings if needed, but they are already rendered by PHP
            }
        });
    });

    // Save Invoice Settings
    const invoiceSettingsForm = document.getElementById('invoiceSettingsForm');
    if (invoiceSettingsForm) {
        invoiceSettingsForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const formData = new FormData();
            formData.append('action', 'saveSettings');
            formData.append('company_name', document.getElementById('companyName').value);
            formData.append('company_address', document.getElementById('companyAddress').value);
            formData.append('logo_url', document.getElementById('companyLogo').value);
            formData.append('signature_text', document.getElementById('companySignature').value);

            fetch('invoice.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                alert(data.message);
            })
            .catch(error => console.error('Error:', error));
        });
    }

    // Download PDF
    const downloadInvoiceBtn = document.getElementById('downloadInvoiceBtn');
    if (downloadInvoiceBtn) {
        downloadInvoiceBtn.addEventListener('click', () => {
            const invoiceCard = document.getElementById('invoiceCard');
            const { jsPDF } = window.jspdf;
            
            html2canvas(invoiceCard, { scale: 2 }).then(canvas => {
                const imgData = canvas.toDataURL('image/png');
                const pdf = new jsPDF('p', 'mm', 'a4');
                const imgProps = pdf.getImageProperties(imgData);
                const pdfWidth = pdf.internal.pageSize.getWidth();
                const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;
                pdf.addImage(imgData, 'PNG', 0, 0, pdfWidth, pdfHeight);
                pdf.save(`invoice_${document.getElementById('invoiceNumber').textContent}.pdf`);
            });
        });
    }

    // Print Invoice
    const printInvoiceBtn = document.getElementById('printInvoiceBtn');
    if (printInvoiceBtn) {
        printInvoiceBtn.addEventListener('click', () => {
            window.print();
        });
    }
});
