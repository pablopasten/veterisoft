<?php
use Illuminate\Support\Facades\Route;
Route::get('/', fn()=>view('landing',['plans'=>\App\Models\Plan::where('active',true)->orderBy('monthly_price')->get()]))->name('home');
