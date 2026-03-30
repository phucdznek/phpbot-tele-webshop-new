<?php

/**
 * Helper: Send or edit message (safer than delete)
 */
function sendWithCleanup($bot, $chatId, $message, $keyboard = null, $oldMessageId = null) {
    // Prepare options
    $options = ['parse_mode' => 'HTML'];
    if ($keyboard) {
        $options['keyboard'] = $keyboard;
    }
    
    if ($oldMessageId) {
        // Try to edit existing message first
        try {
            return $bot->editMessage($chatId, $oldMessageId, $message, $keyboard);
        } catch (Exception $e) {
            // If edit fails (message deleted/too old), send new
            return $bot->sendMessage($chatId, $message, $options);
        }
    } else {
        // Send new message
        return $bot->sendMessage($chatId, $message, $options);
    }
}

/**
 * Helper: Send message with keyboard
 */
function sendMessageWithKeyboard($bot, $chatId, $message, $keyboard = null) {
    $options = ['parse_mode' => 'HTML'];
    if ($keyboard) {
        $options['keyboard'] = $keyboard;
    }
    return $bot->sendMessage($chatId, $message, $options);
}

/**
 * Helper: Edit message with keyboard
 */
function editMessageWithKeyboard($bot, $chatId, $messageId, $message, $keyboard = null) {
    return $bot->editMessage($chatId, $messageId, $message, $keyboard);
}
