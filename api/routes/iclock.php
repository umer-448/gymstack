<?php

use App\Http\Controllers\IclockController;
use Illuminate\Support\Facades\Route;

Route::get('iclock/cdata', [IclockController::class, 'handshake']);
Route::post('iclock/cdata', [IclockController::class, 'receive']);
Route::get('iclock/getrequest', [IclockController::class, 'getRequest']);
Route::post('iclock/devicecmd', [IclockController::class, 'deviceCmd']);
