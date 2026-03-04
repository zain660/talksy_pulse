<?php

use Illuminate\Support\Facades\Route;
use TalksyPulse\Chat\Http\Controllers\ConversationController;
use TalksyPulse\Chat\Http\Controllers\MessageController;
use TalksyPulse\Chat\Http\Controllers\ContactController;
use TalksyPulse\Chat\Http\Controllers\GroupController;
use TalksyPulse\Chat\Http\Controllers\AttachmentController;
use TalksyPulse\Chat\Http\Controllers\ProfileController;

// Conversations
Route::get('/conversations', [ConversationController::class , 'index']);
Route::post('/conversations', [ConversationController::class , 'store']);
Route::get('/conversations/{conversation}', [ConversationController::class , 'show']);
Route::put('/conversations/{conversation}', [ConversationController::class , 'update']);
Route::delete('/conversations/{conversation}', [ConversationController::class , 'destroy']);
Route::post('/conversations/{conversation}/mute', [ConversationController::class , 'toggleMute']);
Route::post('/conversations/{conversation}/pin', [ConversationController::class , 'togglePin']);
Route::post('/conversations/{conversation}/read', [ConversationController::class , 'markAsRead']);

// Messages
Route::get('/conversations/{conversation}/messages', [MessageController::class , 'index']);
Route::post('/conversations/{conversation}/messages', [MessageController::class , 'store']);
Route::put('/messages/{message}', [MessageController::class , 'update']);
Route::delete('/messages/{message}', [MessageController::class , 'destroy']);
Route::post('/messages/{message}/reply', [MessageController::class , 'reply']);
Route::post('/messages/{message}/forward', [MessageController::class , 'forward']);
Route::post('/messages/{message}/react', [MessageController::class , 'react']);
Route::get('/messages/search', [MessageController::class , 'search']);

// Groups
Route::post('/groups', [GroupController::class , 'store']);
Route::put('/groups/{conversation}', [GroupController::class , 'update']);
Route::post('/groups/{conversation}/members', [GroupController::class , 'addMembers']);
Route::delete('/groups/{conversation}/members/{user}', [GroupController::class , 'removeMember']);
Route::put('/groups/{conversation}/members/{user}/role', [GroupController::class , 'updateRole']);
Route::post('/groups/{conversation}/leave', [GroupController::class , 'leave']);

// Contacts
Route::get('/contacts', [ContactController::class , 'index']);
Route::post('/contacts', [ContactController::class , 'store']);
Route::delete('/contacts/{contact}', [ContactController::class , 'destroy']);
Route::post('/contacts/{contact}/block', [ContactController::class , 'toggleBlock']);
Route::post('/contacts/{contact}/favorite', [ContactController::class , 'toggleFavorite']);
Route::get('/users/search', [ContactController::class , 'searchUsers']);

// Attachments
Route::post('/attachments/upload', [AttachmentController::class , 'upload']);

// Profile & Status
Route::get('/profile', [ProfileController::class , 'show']);
Route::put('/profile', [ProfileController::class , 'update']);
Route::post('/profile/avatar', [ProfileController::class , 'updateAvatar']);
Route::post('/online', [ProfileController::class , 'heartbeat']);
Route::post('/typing', [ProfileController::class , 'typing']);
