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
        'unprocessable_image' => 'This image cannot be processed.',
        'option_list_in_use' => 'This value list is used by a field and cannot be deleted.',
        'invalid_owner' => 'This field owner does not exist.',
        'field_in_use' => 'This field is assigned to an owner. Remove its assignments first.',
        'user_has_password' => 'This user already has a password.',
        'user_has_content' => 'This user authored content. Choose another user to reassign it to.',
        'language_inactive' => 'An inactive language cannot be the default.',
        'language_in_use' => 'This language is the default or is in use, so it cannot be deactivated or deleted.',
        'parent_cycle' => 'A page cannot be moved under itself or one of its own descendants.',
        'invalid_parent_type' => 'This parent is not allowed for this content type.',
        'missing_parent_translation' => 'The parent has no translation in the language ":locale".',
        'reserved_slug' => 'This slug is reserved.',
        'content_has_children' => 'This content has children. Move or delete them first.',
        'content_type_cycle' => 'A content type cannot be its own ancestor.',
        'content_type_offenders' => 'Existing content would break the parent rules. First offending ids: :ids.',
        'content_type_in_use' => 'This content type has content and cannot be deleted.',
        'content_type_rule' => 'This content type change is not allowed.',
    ],

    'content' => [
        'parent_missing' => 'The selected parent does not exist.',
        'parent_trashed' => 'The parent is in the trash.',
        'parent_too_deep' => 'This would nest pages deeper than :max levels.',
        'default_translation_required' => 'The default-language translation is required.',
        'slug_required' => 'Enter a slug.',
        'slug_invalid' => 'This slug is not allowed.',
        'slug_taken' => 'This URL is already used by another page.',
        'path_too_long' => 'The resulting URL is too long.',
        'cannot_delete_default_translation' => 'The default-language translation cannot be removed.',
        'translation_has_descendants' => 'Sub-pages are translated into this language; remove those first.',
        'restore_parent_trashed' => 'Restore the parent first.',
        'type_missing' => 'The selected content type does not exist.',
        'type_has_children' => 'The type of content with children cannot be changed.',
        'home_type_locked' => 'The home page cannot change its type.',
    ],

    'tags' => [
        'delete_confirmation' => 'This tag is used by :count content item(s); it will be removed from them.',
    ],
];
