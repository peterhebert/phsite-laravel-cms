<?php

declare(strict_types=1);

return [
    'languages' => [
        'make_default' => 'Make default',
        'locked' => 'The default language or a language in use cannot be deactivated.',
    ],
    'media' => [
        'add_preset' => 'Add preset',
        'preset_help' => 'Presets never upscale. Crop presets use each image\'s focal point.',
        'mode_scale' => 'Scale proportionally to width',
        'mode_crop' => 'Crop to exact size around the focal point',
    ],
    'settings' => [
        'saved' => 'Settings saved.',
        'save' => 'Save',
        'required_presets' => 'The thumb, small, medium and large presets are required.',
    ],
    'invitation' => [
        'subject' => 'You have been invited',
        'intro' => 'An administrator created an account for you. Set your password to get started.',
        'action' => 'Set password',
    ],
    'blocks' => [
        'label' => 'Page blocks',
        'add' => 'Add block',
        'original_size' => 'original',
        'too_many' => 'A page may have at most :max blocks.',
        'unknown_type' => 'Unknown or malformed block.',
        'types' => [
            'hero' => 'Hero',
            'rich_text' => 'Rich text',
            'media_embed' => 'Media embed',
            'call_to_action' => 'Call to action',
            'content_listing' => 'Content listing',
        ],
    ],
    'fields' => [
        'fallback_hint' => 'Falls back to :language when empty',
        'root_directory' => '/ (root)',
        'custom_fields' => 'Custom fields',
    ],
    'validation' => [
        'reserved_handle' => 'This handle is reserved or collides with a language code.',
        'length_min' => 'Must be at least :min characters.',
        'length_max' => 'Must not be longer than :max characters.',
        'length_exact' => 'Must be exactly :exact characters.',
        'email_list' => 'Must be a comma-separated list of valid email addresses.',
        'media_path' => 'Must be an existing relative path in the media library.',
        'media_directory' => 'Must be an existing media directory.',
        'safe_link' => 'Must be an http(s) URL or a path starting with a single slash.',
        'rules_definition' => 'These validation settings are not valid for this field type.',
        'inactive_locale' => 'The language :locale is not active.',
        'wrong_scope' => 'This field is not stored in this scope.',
    ],
    'exceptions' => [
        'option_list_in_use' => 'This value list is used by a field and cannot be deleted.',
        'invalid_owner' => 'This field owner does not exist.',
        'field_in_use' => 'This field is assigned to an owner. Remove its assignments first.',
        'user_has_password' => 'This user already has a password.',
        'user_has_content' => 'This user authored content. Choose another user to reassign it to.',
        'language_inactive' => 'An inactive language cannot be the default.',
        'language_in_use' => 'This language is the default or is in use, so it cannot be deactivated or deleted.',
    ],
];
