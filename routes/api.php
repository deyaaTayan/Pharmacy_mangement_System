<?php

use App\Http\Controllers\Admin\AdminPharmacistController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\PharmacistAuthController;
use App\Http\Controllers\PurchaseInvoiceController;
use App\Http\Controllers\SaleInvoiceController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\SupplierController;
use App\Models\PurchaseInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


//*-------------------------------------------------------------
//*                      Admin Routes 
//*------------------------------------------------------------- 
Route::prefix('admin')->group(function () {
    Route::get('isAdminExists', [AdminAuthController::class, 'isAdminExists']);
    Route::post('register', [AdminAuthController::class, 'register']);
    Route::post('login', [AdminAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'admin'])->group(function () {
        Route::post('logout', [AdminAuthController::class, 'logout']);
        // pharmacists management
        Route::get('getAllPharmacists', [AdminPharmacistController::class, 'getAllPharmacists']);
        Route::post('createPharmacist', [AdminPharmacistController::class, 'createPharmacist']);
        Route::get('showPharmacist/{id}', [AdminPharmacistController::class, 'showPharmacist']);
        Route::post('editPharmacist/{id}', [AdminPharmacistController::class, 'editPharmacist']);
        Route::delete('deletePharmacist/{id}', [AdminPharmacistController::class, 'deletePharmacist']);
    });
});

//*-------------------------------------------------------------
//*                      Pharmacist Routes
//*-------------------------------------------------------------

Route::prefix('pharmacist')->group(function () {
    Route::post('login', [PharmacistAuthController::class, 'login']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [PharmacistAuthController::class, 'logout']);
    });
});


//*----------------------------------------------------------------
//*                     Supplier Routes
//*----------------------------------------------------------------

Route::middleware('auth:sanctum')->group(function () {
    Route::post('createSupplier', [SupplierController::class, 'create']);
    Route::post('updateSupplier/{id}', [SupplierController::class, 'update']);
    Route::get('getAllSuppliers', [SupplierController::class, 'getAllSuppliers']);
    Route::post('deleteSupplier/{id}', [SupplierController::class, 'deleteSupplier']);
    Route::get('searchForSuppliers', [SupplierController::class, 'searchForSuppliers']);
});


//*----------------------------------------------------------------
//*                     Purchase Invoices Routes
//*----------------------------------------------------------------

Route::middleware('auth:sanctum')->group(function () {
    Route::post('createPurchaseInvoice', [PurchaseInvoiceController::class, 'createPurchaseInvoice']);
    Route::get('showAllPurchaseInvoices', [PurchaseInvoiceController::class, 'showAllPurchaseInvoices']);

    // this api to show a specific invoice details by sending Id or invoice number
    Route::get('showSpecificPurchaseInvoiceDetails/{value}', [
        PurchaseInvoiceController::class,
        'showSpecificPurchaseInvoiceDetails'
    ]);
    // this api to delete an invoice by sending (value) => mean ID or invoice_number
    Route::post('deleteAnInvoice/{value}', [PurchaseInvoiceController::class, 'deleteAnInvoice']);

    // 4 api to edit th purchase invoice :
    // to edit purchase invoice (supplier only)
    Route::post('editPurchaseInvoice/{value}', [
        PurchaseInvoiceController::class,
        'editPurchaseInvoice'
    ]);

    Route::post('addBatchesToPurchaseInvoice/{value}', [
        PurchaseInvoiceController::class,
        'addBatchesToPurchaseInvoice'
    ]);

    Route::post('deleteBathesFromInvoice/{value}', [PurchaseInvoiceController::class, 'deleteBathesFromInvoice']);
    Route::post('editBatchesInPurchaseInvoice/{value}', [
        PurchaseInvoiceController::class,
        'editBatchesInPurchaseInvoice'
    ]);
});


//*----------------------------------------------------------------
//*                     Medicine Routes
//*----------------------------------------------------------------

Route::middleware('auth:sanctum')->group(function () {
    Route::get('getAllMedicine', [MedicineController::class, 'getAllMedicine']);
    Route::get('showSpecificMedicine/{value}', [MedicineController::class, 'showSpecificMedicine']);
    Route::get('searchForMedicine', [MedicineController::class, 'searchForMedicine']);
    Route::get('showAlternativeMedicines/{value}', [MedicineController::class, 'showAlternativeMedicines']);
    Route::post('editMedicine/{value}', [MedicineController::class, 'editMedicine']);
    Route::get('expiredMedicinesArchive', [MedicineController::class, 'expiredMedicinesArchive']);
    Route::post('deleteExpiredBatch/{id}', [MedicineController::class, 'deleteExpiredBatch']);
});


//*----------------------------------------------------------------
//*                     SaleInvoice Routes
//*----------------------------------------------------------------


Route::middleware('auth:sanctum')->group(function () {
    Route::post('createSaleInvoice', [SaleInvoiceController::class, 'createSaleInvoice']);
    Route::get('showAllSaleInvoices', [SaleInvoiceController::class, 'showAllSaleInvoices']);
    Route::post('deleteSaleInvoice/{value}', [SaleInvoiceController::class, 'deleteSaleInvoice']);
    // 3 apis to edit the content of invoice
    Route::post('addItemsToSaleInvoice/{value}', [SaleInvoiceController::class, 'addItemsToSaleInvoice']);
    Route::post('deleteItemsFromSaleInvoice/{value}', [SaleInvoiceController::class, 'deleteItemsFromSaleInvoice']);
    Route::post('editItemsInSaleInvoice/{value}', [SaleInvoiceController::class, 'editItemsInSaleInvoice']);
});



//*----------------------------------------------------------------
//*                       Statistics ROUTES => Admin
//*----------------------------------------------------------------


// authorized by admin 
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    // filter invoices by from , to or filter 
    Route::get('showSaleInvoicesFilteredByDate', [SaleInvoiceController::class, 'showSaleInvoicesFilteredByDate']);
    Route::get('showPurchaseInvoicesFilteredByDate', [PurchaseInvoiceController::class, 'showPurchaseInvoicesFilteredByDate']);

    // top selling medicines ? filter , limit
    Route::get('topSellingMedicine', [StatisticsController::class, 'topSellingMedicine']);
    Route::get('profits', [StatisticsController::class, 'profits']);
    Route::get('losses', [StatisticsController::class, 'losses']);
});
