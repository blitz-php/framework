<?php

return [
    /**
     * Makes Honeypot visible or not to human
     */
    'hidden' => true,

    /**
     * Honeypot Label Content
     */
    'label' => 'Fill This Field',

    /**
     * Honeypot Field Name
     */
    'name' => 'honeypot',

    /**
     * Honeypot HTML Template
     */
    'template' => '<label>{label}</label><input type="text" name="{name}" value="">',

    /**
     * Honeypot container
     *
     * If you enabled CSP, you can remove `style="display:none"`.
     */
    'container' => '<div style="display:none">{template}</div>',

    /**
     * The id attribute for Honeypot container tag
     *
     * Used when CSP is enabled.
     */
    'container_id' => 'hpc',
];

