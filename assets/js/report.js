/* Practical Assessment System - Report Helpers (Filter, Print, PDF & Excel Export) */

function printReport() {
  window.print();
}

function saveReportAsPDF(title = 'ERP_Report', elemId = null) {
  const safeFilename = (title ? title.replace(/[^a-zA-Z0-9_-]/g, '_') : 'ERP_Report') + '.pdf';
  
  let targetElem = null;
  if (elemId) {
    targetElem = document.getElementById(elemId);
  }
  if (!targetElem) {
    targetElem = document.querySelector('.container-fluid') || document.body;
  }

  // Clone element to clean up buttons, forms, no-print elements
  const clone = targetElem.cloneNode(true);
  clone.querySelectorAll('.no-print, button, input[type="hidden"], form, .btn, script').forEach(el => el.remove());

  // Wrap clone in a styled container for pdf export
  const pdfContainer = document.createElement('div');
  pdfContainer.style.padding = '20px';
  pdfContainer.style.background = '#ffffff';
  pdfContainer.style.color = '#000000';
  pdfContainer.style.fontFamily = "'Inter', sans-serif";
  pdfContainer.appendChild(clone);

  const pdfOptions = {
    margin:       [0.3, 0.3, 0.3, 0.3],
    filename:     safeFilename,
    image:        { type: 'jpeg', quality: 0.98 },
    html2canvas:  { scale: 2, useCORS: true, logging: false },
    jsPDF:        { unit: 'in', format: 'a4', orientation: 'portrait' }
  };

  const doExport = () => {
    html2pdf().set(pdfOptions).from(pdfContainer).save().then(() => {
      if (pdfContainer.parentNode) {
        pdfContainer.parentNode.removeChild(pdfContainer);
      }
    }).catch(err => {
      console.error('html2pdf generation error, fallback to print:', err);
      printElement(elemId || targetElem.id, title);
    });
  };

  if (typeof html2pdf !== 'undefined') {
    doExport();
  } else {
    // Dynamically load html2pdf script if not loaded
    const script = document.createElement('script');
    script.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
    script.onload = doExport;
    script.onerror = function() {
      printElement(elemId || targetElem.id, title);
    };
    document.head.appendChild(script);
  }
}

function printElement(elemId, title = 'Practical Assessment ERP Report') {
  const elem = document.getElementById(elemId);
  if (!elem) return;

  const clone = elem.cloneNode(true);
  clone.querySelectorAll('.no-print, button, input[type="hidden"], form').forEach(el => el.remove());

  const printWin = window.open('', '', 'width=1000,height=800');
  printWin.document.write(`
    <!DOCTYPE html>
    <html>
    <head>
      <title>${title}</title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
      <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
      <style>
        body { font-family: 'Inter', sans-serif; padding: 20px; background: #fff; color: #000; }
        .no-print { display: none !important; }
        .table { width: 100% !important; border-collapse: collapse !important; }
        .table th, .table td { border: 1px solid #dee2e6 !important; padding: 6px 10px !important; }
        .badge { border: 1px solid #6c757d; color: #000 !important; background: transparent !important; }
      </style>
    </head>
    <body>
      ${clone.innerHTML}
    </body>
    </html>
  `);
  printWin.document.close();
  printWin.focus();
  setTimeout(() => {
    printWin.print();
    printWin.close();
  }, 600);
}

function exportTableToExcel(tableID, filename = 'erp_report_data') {
  const tableSelect = document.getElementById(tableID);
  if (!tableSelect) return;

  const clone = tableSelect.cloneNode(true);
  clone.querySelectorAll('.no-print, button, input[type="hidden"]').forEach(el => el.remove());

  const tableHTML = clone.outerHTML;
  const dataType = 'application/vnd.ms-excel;charset=utf-8;';
  filename = (filename ? filename : 'erp_report_data') + '.xls';

  const blob = new Blob(['\ufeff' + tableHTML], { type: dataType });
  const url = URL.createObjectURL(blob);
  const downloadLink = document.createElement('a');
  downloadLink.href = url;
  downloadLink.download = filename;
  document.body.appendChild(downloadLink);
  downloadLink.click();
  document.body.removeChild(downloadLink);
  URL.revokeObjectURL(url);
}

function exportElementToExcel(containerID, filename = 'erp_report_data') {
  const container = document.getElementById(containerID);
  if (!container) return;

  const clone = container.cloneNode(true);
  clone.querySelectorAll('.no-print, button, input[type="hidden"], form').forEach(el => el.remove());

  const html = `
    <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
    <head><meta charset="utf-8"><style>table { border-collapse: collapse; } th, td { border: 1px solid #ccc; padding: 5px; }</style></head>
    <body>${clone.innerHTML}</body>
    </html>
  `;

  const blob = new Blob(['\ufeff' + html], { type: 'application/vnd.ms-excel;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const downloadLink = document.createElement('a');
  downloadLink.href = url;
  downloadLink.download = (filename ? filename : 'erp_report_data') + '.xls';
  document.body.appendChild(downloadLink);
  downloadLink.click();
  document.body.removeChild(downloadLink);
  URL.revokeObjectURL(url);
}
