
</main>
        </div>
    </div>

    <!-- Loading Spinner -->
    <div id="loading-spinner" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center">
        <div class="bg-white p-6 rounded-lg flex items-center space-x-4">
            <div class="loading w-6 h-6 border-2 border-blue-500 border-t-transparent rounded-full"></div>
            <span class="text-gray-700">Loading...</span>
        </div>
    </div>

    <!-- PDF Viewer Modal -->
    <div id="pdf-modal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg w-full max-w-4xl h-5/6 flex flex-col">
                <div class="p-4 border-b flex justify-between items-center">
                    <h3 class="text-lg font-semibold">Document Viewer</h3>
                    <button id="close-pdf-modal" class="text-gray-500 hover:text-gray-700">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
                <div class="flex-1 p-4">
                    <iframe id="pdf-frame" class="w-full h-full border-0"></iframe>
                </div>
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div id="confirmation-modal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg w-full max-w-md">
                <div class="p-6">
                    <div class="flex items-center mb-4">
                        <div class="flex-shrink-0">
                            <i class="fas fa-exclamation-triangle text-yellow-500 text-2xl"></i>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-lg font-medium text-gray-900">Confirmation Required</h3>
                        </div>
                    </div>
                    <div class="mb-6">
                        <p id="confirmation-message" class="text-sm text-gray-500">
                            Are you sure you want to perform this action?
                        </p>
                    </div>
                    <div class="flex justify-end space-x-3">
                        <button id="confirmation-cancel" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50">
                            Cancel
                        </button>
                        <button id="confirmation-confirm" class="px-4 py-2 text-sm font-medium text-white bg-red-600 border border-transparent rounded-md hover:bg-red-700">
                            Confirm
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notifications -->
    <div id="toast-container" class="fixed top-4 right-4 z-60 space-y-2">
        <!-- Toast notifications will be dynamically added here -->
    </div>
        <script>
        // Enhanced sidebar and scanner functionality
        document.addEventListener('DOMContentLoaded', function() {
            const menuToggle = document.getElementById('menu-toggle');
            const sidebar = document.getElementById('sidebar');
            const sidebarClose = document.getElementById('sidebar-close');
            const sidebarOverlay = document.getElementById('sidebar-overlay');
            const scanToggle = document.getElementById('scan-toggle');
            const desktopScan = document.getElementById('desktop-scan');
            const scannerModal = document.getElementById('scanner-modal');
            const closeScannerBtn = document.getElementById('close-scanner');

            // Sidebar functionality
            function openSidebar() {
                if (sidebar) {
                    sidebar.classList.remove('sidebar-closed');
                    if (sidebarOverlay) {
                        sidebarOverlay.classList.remove('hidden');
                    }
                }
            }

            function closeSidebar() {
                if (sidebar) {
                    sidebar.classList.add('sidebar-closed');
                    if (sidebarOverlay) {
                        sidebarOverlay.classList.add('hidden');
                    }
                }
            }

            // Event listeners for sidebar
            if (menuToggle) {
                menuToggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    console.log('Menu toggle clicked');
                    openSidebar();
                });
            }

            if (sidebarClose) {
                sidebarClose.addEventListener('click', function(e) {
                    e.preventDefault();
                    closeSidebar();
                });
            }

            if (sidebarOverlay) {
                sidebarOverlay.addEventListener('click', closeSidebar);
            }

            // Close sidebar on escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && sidebar && !sidebar.classList.contains('sidebar-closed')) {
                    closeSidebar();
                }
            });

            // QR Scanner functionality
            let html5QrcodeScanner;

            function initScanner() {
                if (html5QrcodeScanner) {
                    html5QrcodeScanner.clear().catch(err => {
                        console.log('Scanner clear error:', err);
                    });
                }

                html5QrcodeScanner = new Html5QrcodeScanner(
                    "qr-reader",
                    { 
                        fps: 10, 
                        qrbox: { width: 250, height: 250 },
                        aspectRatio: 1.0,
                        experimentalFeatures: {
                            useBarCodeDetectorIfSupported: true
                        }
                    },
                    false
                );

                html5QrcodeScanner.render(onScanSuccess, onScanFailure);
            }

            function onScanSuccess(decodedText, decodedResult) {
                document.getElementById('scanned-code').textContent = decodedText;
                document.getElementById('scanner-result').classList.remove('hidden');
                document.getElementById('qr-reader').style.display = 'none';
                
                // Stop the scanner
                if (html5QrcodeScanner) {
                    html5QrcodeScanner.clear().catch(err => {
                        console.log('Scanner clear error:', err);
                    });
                }
                
                // Set up view asset button
                document.getElementById('view-asset').onclick = function() {
                    window.location.href = '<?php echo BASE_URL; ?>/assets/view.php?barcode=' + encodeURIComponent(decodedText);
                };
            }

            function onScanFailure(error) {
                // Handle scan failure silently to avoid console spam
                // Only log actual errors, not "No QR code found" messages
                if (!error.includes('No QR code found')) {
                    console.log('QR scan error:', error);
                }
            }

            function openScanner() {
                if (scannerModal) {
                    scannerModal.classList.remove('hidden');
                    // Small delay to ensure modal is visible before initializing scanner
                    setTimeout(initScanner, 100);
                }
            }

            function closeScanner() {
                if (html5QrcodeScanner) {
                    html5QrcodeScanner.clear().catch(err => {
                        console.log('Scanner clear error:', err);
                    });
                }
                if (scannerModal) {
                    scannerModal.classList.add('hidden');
                }
                // Reset scanner UI
                const scannerResult = document.getElementById('scanner-result');
                const qrReader = document.getElementById('qr-reader');
                if (scannerResult) scannerResult.classList.add('hidden');
                if (qrReader) qrReader.style.display = 'block';
            }

            // Scanner event listeners
            if (scanToggle) {
                scanToggle.addEventListener('click', openScanner);
            }

            if (desktopScan) {
                desktopScan.addEventListener('click', openScanner);
            }

            if (closeScannerBtn) {
                closeScannerBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    closeScanner();
                });
            }


            // Close scanner on escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && scannerModal && !scannerModal.classList.contains('hidden')) {
                    closeScanner();
                }
            });

            // Close scanner when clicking outside modal
            if (scannerModal) {
                scannerModal.addEventListener('click', function(e) {
                    if (e.target === scannerModal) {
                        closeScanner();
                    }
                });
            }
        });
    </script>

    <script>
        // Common JavaScript functions
        
        // Show loading spinner
        function showLoading() {
            document.getElementById('loading-spinner').classList.remove('hidden');
        }

        // Hide loading spinner
        function hideLoading() {
            document.getElementById('loading-spinner').classList.add('hidden');
        }

        // Show PDF modal
        function showPDF(url) {
            document.getElementById('pdf-frame').src = url;
            document.getElementById('pdf-modal').classList.remove('hidden');
        }

        // Close PDF modal
        document.getElementById('close-pdf-modal').addEventListener('click', function() {
            document.getElementById('pdf-modal').classList.add('hidden');
            document.getElementById('pdf-frame').src = '';
        });

        // Confirmation modal functionality
        let confirmationCallback = null;

        function showConfirmation(message, callback) {
            document.getElementById('confirmation-message').textContent = message;
            confirmationCallback = callback;
            document.getElementById('confirmation-modal').classList.remove('hidden');
        }

        document.getElementById('confirmation-confirm').addEventListener('click', function() {
            document.getElementById('confirmation-modal').classList.add('hidden');
            if (confirmationCallback) {
                confirmationCallback();
                confirmationCallback = null;
            }
        });

        document.getElementById('confirmation-cancel').addEventListener('click', function() {
            document.getElementById('confirmation-modal').classList.add('hidden');
            confirmationCallback = null;
        });

        // Delete confirmation for forms
        function confirmDelete(itemType, itemName, form) {
            showConfirmation(
                `Are you sure you want to delete this ${itemType}: "${itemName}"? This action cannot be undone.`,
                function() {
                    if (form) {
                        form.submit();
                    }
                }
            );
        }

        // Toast notification system
        function showToast(message, type = 'info', duration = 5000) {
            const toastContainer = document.getElementById('toast-container');
            const toast = document.createElement('div');
            
            let bgColor = 'bg-blue-500';
            let icon = 'fas fa-info-circle';
            
            switch(type) {
                case 'success':
                    bgColor = 'bg-green-500';
                    icon = 'fas fa-check-circle';
                    break;
                case 'error':
                    bgColor = 'bg-red-500';
                    icon = 'fas fa-exclamation-circle';
                    break;
                case 'warning':
                    bgColor = 'bg-yellow-500';
                    icon = 'fas fa-exclamation-triangle';
                    break;
            }
            
            toast.className = `${bgColor} text-white px-6 py-3 rounded-lg shadow-lg flex items-center space-x-3 min-w-96`;
            toast.innerHTML = `
                <i class="${icon}"></i>
                <span>${message}</span>
                <button onclick="this.parentElement.remove()" class="ml-auto text-white hover:text-gray-200">
                    <i class="fas fa-times"></i>
                </button>
            `;
            
            toastContainer.appendChild(toast);
            
            // Auto remove after duration
            if (duration > 0) {
                setTimeout(() => {
                    if (toast.parentElement) {
                        toast.remove();
                    }
                }, duration);
            }
        }

        // Form validation helpers
        function validateRequired(input, fieldName) {
            const value = input.value.trim();
            const errorElement = document.getElementById(input.id + '-error');
            
            if (!value) {
                if (errorElement) {
                    errorElement.textContent = `${fieldName} is required.`;
                    errorElement.classList.remove('hidden');
                }
                input.classList.add('border-red-500');
                return false;
            } else {
                if (errorElement) {
                    errorElement.textContent = '';
                    errorElement.classList.add('hidden');
                }
                input.classList.remove('border-red-500');
                return true;
            }
        }

        function validateEmail(input) {
            const email = input.value.trim();
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            const errorElement = document.getElementById(input.id + '-error');
            
            if (email && !emailRegex.test(email)) {
                if (errorElement) {
                    errorElement.textContent = 'Please enter a valid email address.';
                    errorElement.classList.remove('hidden');
                }
                input.classList.add('border-red-500');
                return false;
            } else {
                if (errorElement) {
                    errorElement.textContent = '';
                    errorElement.classList.add('hidden');
                }
                input.classList.remove('border-red-500');
                return true;
            }
        }

        // Auto-hide flash messages
        setTimeout(function() {
            const flashMessages = document.querySelectorAll('[class*="notification"]');
            flashMessages.forEach(function(message) {
                message.style.transition = 'opacity 0.5s ease-out';
                message.style.opacity = '0';
                setTimeout(function() {
                    if (message.parentElement) {
                        message.remove();
                    }
                }, 500);
            });
        }, 5000);

        // Pagination helpers
        function goToPage(page) {
            const url = new URL(window.location);
            url.searchParams.set('page', page);
            window.location.href = url.toString();
        }

        // Search functionality
        function performSearch(query, searchType = 'all') {
            if (query.length < 2) return;
            
            showLoading();
            
            // This would be implemented per page as needed
            // Each page can override this function for specific search functionality
        }

        // Copy to clipboard functionality
        function copyToClipboard(text, successMessage = 'Copied to clipboard!') {
            navigator.clipboard.writeText(text).then(function() {
                showToast(successMessage, 'success', 2000);
            }).catch(function() {
                showToast('Failed to copy to clipboard', 'error');
            });
        }

        // Auto-resize textareas
        document.addEventListener('DOMContentLoaded', function() {
            const textareas = document.querySelectorAll('textarea[data-auto-resize]');
            textareas.forEach(function(textarea) {
                textarea.addEventListener('input', function() {
                    this.style.height = 'auto';
                    this.style.height = (this.scrollHeight) + 'px';
                });
            });
        });

        // Mobile-friendly click handlers
        if ('ontouchstart' in window) {
            document.body.classList.add('touch-device');
        }

        // Service Worker for offline functionality (optional)
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('<?php echo BASE_URL; ?>/sw.js').then(function(registration) {
                    // Service worker registered successfully
                }).catch(function(registrationError) {
                    // Service worker registration failed
                });
            });
        }
    </script>

    <!-- Footer -->
    <!-- Wrap your entire page content -->
    <footer class="bg-gray-800 text-white text-center py-4">
        <p>&copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?>. All rights reserved.</p>
        <p class="text-sm text-gray-400 mt-1">Version 1.0.0</p>
    </footer>

</body>
</html>