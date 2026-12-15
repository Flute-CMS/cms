<?php

return [
    'title' => 'Backups',
    'description' => 'A copy of your site files to roll back to after a bad update or a broken module.',
    'summary' => 'Backups: :total, total size :size. Download one to keep it off this server.',

    'table' => [
        'type' => 'Type',
        'name' => 'Name',
        'filename' => 'File',
        'size' => 'Size',
        'date' => 'Created',
        'actions' => 'Actions',
        'empty' => 'No backups yet',
        'empty_hint' => 'Make one before updating Flute or installing a module. Restoring takes one click.',
    ],

    'types' => [
        'module' => 'Module',
        'theme' => 'Theme',
        'modules' => 'All modules',
        'themes' => 'All themes',
        'cms' => 'Engine',
        'full' => 'Files and database',
        'vendor' => 'Vendor',
        'composer' => 'Composer',
    ],

    'metrics' => [
        'total_backups' => 'Total Backups',
        'total_size' => 'Total Size',
    ],

    'actions' => [
        'create' => 'Create a backup',
        'backup_module' => 'Backup Module',
        'backup_theme' => 'Backup Theme',
        'backup_all_modules' => 'Backup All Modules',
        'backup_all_themes' => 'Backup All Themes',
        'backup_cms' => 'Backup CMS Core',
        'backup_full' => 'Full Backup',
        'download' => 'Download',
        'delete' => 'Delete',
        'restore' => 'Restore',
        'refresh' => 'Refresh',
        'create_backup' => 'Create a backup',
    ],

    'targets' => [
        'full' => 'The whole site: engine, modules, themes, settings, private uploads and a database dump',
        'cms' => 'Engine and settings only, without modules and themes',
        'modules' => 'All modules',
        'themes' => 'All themes',
        'module' => 'One module',
        'theme' => 'One theme',
    ],

    'fields' => [
        'target' => [
            'label' => 'What to copy',
            'help' => 'A full backup carries the database dump database.sql, which you import by hand. Site and engine backups hold the encryption key and the database password: do not hand the archive to anyone.',
        ],
        'module' => [
            'label' => 'Module',
        ],
        'theme' => [
            'label' => 'Theme',
        ],
    ],

    'filters' => [
        'storage' => 'Storage',
        'storage_zip' => 'Archives',
        'storage_dir' => 'Folders',
    ],

    'modal' => [
        'backup_module_title' => 'Create Module Backup',
        'backup_theme_title' => 'Create Theme Backup',
        'select_module' => 'Select Module',
        'select_theme' => 'Select Theme',
    ],

    'confirmations' => [
        'delete_named' => 'Delete the backup ":name" from :date?',
        'restore_named' => 'Restore files from the backup ":name" made :date? Current files will be overwritten.',
        'backup_all_modules' => 'Are you sure you want to backup all modules?',
        'backup_all_themes' => 'Are you sure you want to backup all themes?',
        'backup_cms' => 'Are you sure you want to backup the CMS core?',
        'backup_full' => 'Are you sure you want to create a full backup? This may take some time.',
        'delete' => 'Are you sure you want to delete this backup?',
        'download' => 'A full or core backup holds the database password and site keys. Keep the file private.',
        'restore' => 'Are you sure you want to restore from this backup? Current files will be overwritten.',
    ],

    'messages' => [
        'backup_created' => 'Backup created: :filename',
        'backup_queued' => 'Backup started. It will appear in the list in a minute.',
        'backup_done' => 'Backup created.',
        'restore_queued' => 'Restore queued. It will run in the background.',
        'backup_error' => 'Backup error: :message',
        'backup_deleted' => 'Backup deleted',
        'delete_error' => 'Delete error: :message',
        'download_error' => 'Download error: :message',
        'list_refreshed' => 'List refreshed',
        'restore_success' => 'Backup restored. Cache cleared.',
        'restore_error' => 'Restore error: :message',
        'nothing_selected' => 'Nothing selected.',
        'bulk_deleted' => 'Deleted :done backup(s), skipped :skipped.',
    ],

    'errors' => [
        'module_not_found' => 'Module not found',
        'module_path_not_found' => 'Module directory not found',
        'theme_path_not_found' => 'Theme directory not found',
        'modules_path_not_found' => 'Modules directory not found',
        'themes_path_not_found' => 'Themes directory not found',
        'cannot_create_zip' => 'Cannot create ZIP archive',
        'cannot_open_zip' => 'Cannot open ZIP archive',
        'backup_not_found' => 'Backup not found',
        'cannot_determine_destination' => 'Cannot determine restore destination',
        'unknown_backup_type' => 'Unknown backup type',
        'restore_swap_failed' => 'Could not swap the folder: the current version was left in place',
    ],
];
