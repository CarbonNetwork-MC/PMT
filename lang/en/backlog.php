<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backlog Language Lines - English
    |--------------------------------------------------------------------------
    |
    */

    'titles' => [
        'backlog_overview' => 'Backlog Overview',
        'create_bucket' => 'Create Bucket',
        'create_card' => 'Create Card',
        'delete_bucket' => 'Delete Bucket',
        'delete_card' => 'Delete Card',
        'delete_task' => 'Delete Task',
        'edit_bucket' => 'Edit Bucket',
    ],
        
        
    'labels' => [
        'bucket_name' => 'Bucket Name',
        'buckets' => 'Buckets',
        'card_title' => 'Card Title',
        'no_cards' => 'No Cards in this backlog',
        'total_cards' => 'Total Cards',
        'no_backlog' => 'No backlogs found, please create one to get started.',
        'select_bucket' => 'Please select a backlog bucket to view its cards.',
    ],

    'messages' => [
        'confirm_delete_bucket' => 'Are you sure you want to delete this backlog bucket? <br><b>This action cannot be undone.</b>',
        'confirm_delete_card' => 'Are you sure you want to delete this card? <br><b>This action cannot be undone.</b>',
        'confirm_delete_task' => 'Are you sure you want to delete this task? <br><b>This action cannot be undone.</b>',
    ],

    'toasts' => [
        'bucket_name_required' => 'Bucket name is required.',
        'bucket_created' => 'Bucket <b>:bucket</b> created successfully.',
        'bucket_deleted' => 'Bucket <b>:bucket</b> deleted successfully.',
        'bucket_updated' => 'Bucket <b>:bucket</b> updated successfully.',
        'card_assigned_to_me' => 'Card <b>:card</b> was assigned to you.',
        'card_created' => 'Card <b>:card</b> created successfully.',
        'card_deleted' => 'Card <b>:card</b> deleted successfully.',
    ],

    'placeholders' => [
        'bucket_name' => 'Enter bucket name',
        'card_title' => 'Enter card title',
        'task_description' => 'Enter task description...',
    ],

];