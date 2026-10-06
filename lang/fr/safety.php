<?php

return [
    'reasons' => [
        'spam' => 'Spam ou promotion non sollicitée',
        'harassment' => 'Harcèlement ou abus',
        'fraud' => 'Fraude ou arnaque',
        'illegal' => 'Bois illégal ou contenu illégal',
        'inappropriate' => 'Contenu inapproprié ou choquant',
        'other' => 'Autre chose',
    ],
    'errors' => [
        'report_target_not_found' => "Nous n'avons pas trouvé l'élément que vous souhaitez signaler.",
        'cannot_report_self' => 'Vous ne pouvez pas vous signaler vous-même ni signaler votre propre contenu.',
        'note_too_long' => 'La note ne peut pas dépasser 1000 caractères.',
    ],
    'report_staff' => [
        'subject' => 'Nouveau signalement : :kind (:reason)',
        'title' => 'Contenu signalé',
        'heading' => 'Un utilisateur a signalé : :kind',
        'reason' => 'Motif',
        'kind' => 'Élément signalé',
        'note' => "Note de l'auteur du signalement",
        'action' => 'Examiner le signalement',
        'why' => 'Vous recevez ce message car vous pouvez examiner les signalements sur la plateforme.',
    ],
];
