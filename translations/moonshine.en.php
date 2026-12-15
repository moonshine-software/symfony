<?php

return [
    'ui' => [
        'home' => 'Home',
        'profile' => 'Profile',
        'dashboard' => 'Dashboard',
        'add' => 'Add',
        'create' => 'Create',
        'edit' => 'Edit',
        'show' => 'Show',
        'save' => 'Save',
        'saved' => 'Saved',
        'saved_error' => 'Error',
        'filters' => 'Filters',
        'search' => 'Search',
        'reset' => 'Reset',
        'total' => 'Total',
        'deleted' => 'Deleted',
        'delete' => 'Delete',
        'deleting' => 'Deleting',
        'download' => 'Download',
        'export' => 'Export',
        'import' => 'Import',
        'cancel' => 'Cancel',
        'confirm' => 'Confirm',
        'close' => 'Close',
        'confirm_message' => 'Are you sure?',
        'back' => 'Back',
        'more' => 'More',
        'all_sections' => 'All sections',
        'file' => 'File',
        'loading' => 'Loading ...',
        'notfound' => 'Records not found',
        'collapse_menu' => 'Collapse menu',
        '404' => 'Houston we have a problem page not found',
        'copied' => 'Copied!',
        'notifications' => [
            'title' => 'Notifications',
            'mark_as_read_all' => 'Mark all as read',
            'mark_as_read' => 'Mark as read',
        ],
        'login' => [
            'title' => 'Welcome to :moonshine_title!',
            'description' => 'Please sign-in to your account',
            'authorization' => 'Authorization',
            'remember_me' => 'Remember me',
            'login' => 'Log in',
            'logout' => 'Log out',
            'username' => 'Username',
            'email' => 'E-mail',
            'password' => 'Password',
        ],
        'resource' => [
            'system' => 'System',
            'role' => 'Roles',
            'name' => 'Name',
            'email' => 'E-mail',
            'password' => 'Password',
            'repeat_password' => 'Repeat password',
            'avatar' => 'Avatar',
            'created_at' => 'Created At',
            'admins_title' => 'Admins',
            'role_title' => 'Roles',
            'role_name' => 'Title',

            'main_information' => 'Main information',
            'change_password' => 'Change password',

            'queued' => 'Queued',

            'export' => [
                'exported' => 'File exported',
            ],

            'import' => [
                'imported' => 'Imported',
                'file_required' => 'File is required',
                'extension_not_supported' => 'File extension not supported',
            ],
        ],
        'select' => [
            'no_results' => 'No results found',
            'no_options' => 'No options to choose from',
            'add_item' => 'Press Enter to add :value',
            'unique_item' => 'Only unique values can be added',
            'custom_add_item' => 'Only values matching specific conditions can be added',
            'max_item' => 'Only :count values can be added',
            'remove_item' => 'Remove item',
            'clear_all' => 'Clear all',
        ],
    ],
    'auth' => [
        'failed' => 'These credentials do not match our records.',
        'password' => 'The provided password is incorrect.',
        'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    ],
    'pagination' => [
        'showing' => 'Showing',
        'of' => 'of',
        'to' => 'to',
        'results' => 'results',
        'previous' => '&laquo; Previous',
        'next' => 'Next &raquo;',
    ],

    'validation' => [
        'accepted' => 'The :attribute must be accepted.',
        'accepted_if' => 'The :attribute must be accepted when :other is :value.',
        'active_url' => 'The :attribute is not a valid URL.',
        'after' => 'The :attribute must be a date after :date.',
        'after_or_equal' => 'The :attribute must be a date after or equal to :date.',
        'alpha' => 'The :attribute must only contain letters.',
        'alpha_dash' => 'The :attribute must only contain letters, numbers, dashes and underscores.',
        'alpha_num' => 'The :attribute must only contain letters and numbers.',
        'array' => 'The :attribute must be an array.',
        'before' => 'The :attribute must be a date before :date.',
        'before_or_equal' => 'The :attribute must be a date before or equal to :date.',
        'between' => [
            'array' => 'The :attribute must have between :min and :max items.',
            'file' => 'The :attribute must be between :min and :max kilobytes.',
            'numeric' => 'The :attribute must be between :min and :max.',
            'string' => 'The :attribute must be between :min and :max characters.',
        ],
        'boolean' => 'The :attribute field must be true or false.',
        'confirmed' => 'The :attribute confirmation does not match.',
        'current_password' => 'The password is incorrect.',
        'date' => 'The :attribute is not a valid date.',
        'date_equals' => 'The :attribute must be a date equal to :date.',
        'date_format' => 'The :attribute does not match the format :format.',
        'declined' => 'The :attribute must be declined.',
        'declined_if' => 'The :attribute must be declined when :other is :value.',
        'different' => 'The :attribute and :other must be different.',
        'digits' => 'The :attribute must be :digits digits.',
        'digits_between' => 'The :attribute must be between :min and :max digits.',
        'dimensions' => 'The :attribute has invalid image dimensions.',
        'distinct' => 'The :attribute field has a duplicate value.',
        'email' => 'The :attribute must be a valid email address.',
        'ends_with' => 'The :attribute must end with one of the following: :values.',
        'enum' => 'The selected :attribute is invalid.',
        'exists' => 'The selected :attribute is invalid.',
        'file' => 'The :attribute must be a file.',
        'filled' => 'The :attribute field must have a value.',
        'gt' => [
            'array' => 'The :attribute must have more than :value items.',
            'file' => 'The :attribute must be greater than :value kilobytes.',
            'numeric' => 'The :attribute must be greater than :value.',
            'string' => 'The :attribute must be greater than :value characters.',
        ],
        'gte' => [
            'array' => 'The :attribute must have :value items or more.',
            'file' => 'The :attribute must be greater than or equal to :value kilobytes.',
            'numeric' => 'The :attribute must be greater than or equal to :value.',
            'string' => 'The :attribute must be greater than or equal to :value characters.',
        ],
        'image' => 'The :attribute must be an image.',
        'in' => 'The selected :attribute is invalid.',
        'in_array' => 'The :attribute field does not exist in :other.',
        'integer' => 'The :attribute must be an integer.',
        'ip' => 'The :attribute must be a valid IP address.',
        'ipv4' => 'The :attribute must be a valid IPv4 address.',
        'ipv6' => 'The :attribute must be a valid IPv6 address.',
        'json' => 'The :attribute must be a valid JSON string.',
        'lt' => [
            'array' => 'The :attribute must have less than :value items.',
            'file' => 'The :attribute must be less than :value kilobytes.',
            'numeric' => 'The :attribute must be less than :value.',
            'string' => 'The :attribute must be less than :value characters.',
        ],
        'lte' => [
            'array' => 'The :attribute must not have more than :value items.',
            'file' => 'The :attribute must be less than or equal to :value kilobytes.',
            'numeric' => 'The :attribute must be less than or equal to :value.',
            'string' => 'The :attribute must be less than or equal to :value characters.',
        ],
        'mac_address' => 'The :attribute must be a valid MAC address.',
        'max' => [
            'array' => 'The :attribute must not have more than :max items.',
            'file' => 'The :attribute must not be greater than :max kilobytes.',
            'numeric' => 'The :attribute must not be greater than :max.',
            'string' => 'The :attribute must not be greater than :max characters.',
        ],
        'mimes' => 'The :attribute must be a file of type: :values.',
        'mimetypes' => 'The :attribute must be a file of type: :values.',
        'min' => [
            'array' => 'The :attribute must have at least :min items.',
            'file' => 'The :attribute must be at least :min kilobytes.',
            'numeric' => 'The :attribute must be at least :min.',
            'string' => 'The :attribute must be at least :min characters.',
        ],
        'multiple_of' => 'The :attribute must be a multiple of :value.',
        'not_in' => 'The selected :attribute is invalid.',
        'not_regex' => 'The :attribute format is invalid.',
        'numeric' => 'The :attribute must be a number.',
        'present' => 'The :attribute field must be present.',
        'prohibited' => 'The :attribute field is prohibited.',
        'prohibited_if' => 'The :attribute field is prohibited when :other is :value.',
        'prohibited_unless' => 'The :attribute field is prohibited unless :other is in :values.',
        'prohibits' => 'The :attribute field prohibits :other from being present.',
        'regex' => 'The :attribute format is invalid.',
        'required' => 'The :attribute field is required.',
        'required_array_keys' => 'The :attribute field must contain entries for: :values.',
        'required_if' => 'The :attribute field is required when :other is :value.',
        'required_unless' => 'The :attribute field is required unless :other is in :values.',
        'required_with' => 'The :attribute field is required when :values is present.',
        'required_with_all' => 'The :attribute field is required when :values are present.',
        'required_without' => 'The :attribute field is required when :values is not present.',
        'required_without_all' => 'The :attribute field is required when none of :values are present.',
        'same' => 'The :attribute and :other must match.',
        'size' => [
            'array' => 'The :attribute must contain :size items.',
            'file' => 'The :attribute must be :size kilobytes.',
            'numeric' => 'The :attribute must be :size.',
            'string' => 'The :attribute must be :size characters.',
        ],
        'starts_with' => 'The :attribute must start with one of the following: :values.',
        'string' => 'The :attribute must be a string.',
        'timezone' => 'The :attribute must be a valid timezone.',
        'unique' => 'The :attribute has already been taken.',
        'uploaded' => 'The :attribute failed to upload.',
        'url' => 'The :attribute must be a valid URL.',
        'uuid' => 'The :attribute must be a valid UUID.',

        /*
        |--------------------------------------------------------------------------
        | Custom Validation Language Lines
        |--------------------------------------------------------------------------
        |
        | Here you may specify custom validation messages for attributes using the
        | convention "attribute.rule" to name the lines. This makes it quick to
        | specify a specific custom language line for a given attribute rule.
        |
        */

        'custom' => [
            'attribute-name' => [
                'rule-name' => 'custom-message',
            ],
        ],

        /*
        |--------------------------------------------------------------------------
        | Custom Validation Attributes
        |--------------------------------------------------------------------------
        |
        | The following language lines are used to swap our attribute placeholder
        | with something more reader friendly such as "E-Mail Address" instead
        | of "email". This simply helps us make our message more expressive.
        |
        */

        'attributes' => [],
    ]
];