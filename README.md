# Logistics & Consignment Tracking Manager (PWA)

A PHP-based web application and Progressive Web App (PWA) designed for logistics providers to create, track, print, and export official consignment waybills and receipts.

## Key Features

* **Consignment Receipt Generation:** Create structured waybills with auto-generated tracking IDs, sender/consignee details, line items, and dynamic total calculations.
* **Progressive Web App (PWA):** Fully installable on Desktop (Chrome/Edge) and Mobile (Android/iOS) with an offline service worker shell.
* **Barcode & QR Code Integration:** Automatically generates CODE128 barcodes and live tracking QR codes linked directly to the receipt.
* **Digital Canvas Signatures:** Built-in signature pad using touch or mouse input for agents and customers.
* **PDF Export & Native Printing:** Built-in `html2pdf.js` export support alongside clean CSS `@media print` stylesheets.
* **Multi-Currency Support:** Handles line items in USD ($), EUR (€), GBP (£), and NGN (₦).
* **Auto DB Initialization:** Automatically creates the MySQL database (`logistics_db`) and schema structure on the first run.

---

## File Structure

```text
├── consignment_receipt.php  # Main application logic & user interface
├── manifest.json            # PWA app identity & installation configuration
├── sw.js                    # Service worker for offline asset handling
└── README.md                # Project documentation