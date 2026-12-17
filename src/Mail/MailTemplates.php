<?php
declare(strict_types=1);

namespace App\Mail;

/**
 * Modèles des courriels envoyés par le site.
 * Toutes les données variables sont échappées dans la version HTML.
 */
final class MailTemplates
{
    /** Rappel ajouté à chaque courriel : le site est une démonstration (projet de formation). */
    public const DEMO_NOTICE = 'Site de démonstration : Vite & Gourmand est une entreprise fictive (projet de formation). Aucune commande ne sera livrée ni facturée.';

    /** Restitution du matériel prêté (cahier des charges et conditions générales de vente). */
    public const EQUIPMENT_RETURN_DAYS = 10;
    public const EQUIPMENT_FEE = 600;

    public function __construct(private readonly string $appUrl)
    {
    }

    /**
     * @param array{email: string, firstName: string, lastName: string} $user
     */
    public function welcome(array $user): Message
    {
        $menusUrl = $this->url('/menus');

        return $this->message(
            $user,
            'Bienvenue chez Vite & Gourmand',
            [
                sprintf('Bonjour %s,', $user['firstName']),
                'Votre compte Vite & Gourmand est créé. Merci de votre confiance !',
                'Vous pouvez dès à présent commander nos menus, suivre vos commandes et donner votre avis après chaque prestation.',
            ],
            ['label' => 'Découvrir nos menus', 'url' => $menusUrl],
            ['À très bientôt,', 'Julie et José, Vite & Gourmand'],
        );
    }

    /**
     * @param array{email: string, firstName: string, lastName: string} $user
     */
    public function passwordReset(array $user, string $token, int $validityMinutes): Message
    {
        return $this->message(
            $user,
            'Réinitialisation de votre mot de passe',
            [
                sprintf('Bonjour %s,', $user['firstName']),
                'Vous avez demandé à réinitialiser le mot de passe de votre compte Vite & Gourmand.',
                sprintf('Ce lien est valable %d minutes et ne peut servir qu\'une seule fois.', $validityMinutes),
            ],
            ['label' => 'Choisir un nouveau mot de passe', 'url' => $this->url('/reinitialiser-mot-de-passe/' . $token)],
            ['Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre mot de passe actuel reste valable.'],
        );
    }

    /**
     * Confirmation envoyée après une commande.
     *
     * @param array{email: string, firstName: string, lastName: string} $customer
     * @param list<array{string, string}> $details lignes du récapitulatif (libellé, valeur)
     */
    public function orderConfirmation(array $customer, string $orderNumber, array $details): Message
    {
        return $this->message(
            $customer,
            "Confirmation de votre commande $orderNumber",
            [
                sprintf('Bonjour %s,', $customer['firstName']),
                "Merci pour votre commande ! Nous l'avons bien reçue sous le numéro $orderNumber.",
                "Notre équipe va la valider très prochainement. Tant qu'elle n'est pas acceptée, vous pouvez la modifier ou l'annuler depuis votre espace.",
            ],
            ['label' => 'Suivre ma commande', 'url' => $this->url('/mon-espace')],
            ['À très bientôt,', 'Julie et José, Vite & Gourmand'],
            $details,
        );
    }

    /**
     * Confirmation d'une annulation faite par le client depuis son espace.
     *
     * @param array{email: string, firstName: string, lastName: string} $customer
     */
    public function orderCancelled(array $customer, string $orderNumber): Message
    {
        return $this->message(
            $customer,
            "Annulation de votre commande $orderNumber",
            [
                sprintf('Bonjour %s,', $customer['firstName']),
                "Votre commande $orderNumber a bien été annulée. Aucun montant ne vous sera demandé.",
                'Nous espérons vous régaler une prochaine fois !',
            ],
            ['label' => 'Découvrir nos menus', 'url' => $this->url('/menus')],
            ['À très bientôt,', 'Julie et José, Vite & Gourmand'],
        );
    }

    /**
     * Commande modifiée par l'équipe après avoir contacté le client : motif et nouveau récapitulatif.
     *
     * @param array{email: string, firstName: string, lastName: string} $customer
     * @param list<array{string, string}> $details
     */
    public function orderUpdatedByStaff(array $customer, string $orderNumber, string $reason, array $details): Message
    {
        return $this->message(
            $customer,
            "Modification de votre commande $orderNumber",
            [
                sprintf('Bonjour %s,', $customer['firstName']),
                "Suite à notre échange, nous avons modifié votre commande $orderNumber.",
                "Motif : $reason",
                'Voici le nouveau récapitulatif :',
            ],
            ['label' => 'Voir ma commande', 'url' => $this->url('/mon-espace')],
            ['À très bientôt,', 'Julie et José, Vite & Gourmand'],
            $details,
        );
    }

    /**
     * Commande annulée par l'équipe après avoir contacté le client.
     *
     * @param array{email: string, firstName: string, lastName: string} $customer
     */
    public function orderCancelledByStaff(array $customer, string $orderNumber, string $reason): Message
    {
        return $this->message(
            $customer,
            "Annulation de votre commande $orderNumber",
            [
                sprintf('Bonjour %s,', $customer['firstName']),
                "Suite à notre échange, votre commande $orderNumber a été annulée. Aucun montant ne vous sera demandé.",
                "Motif : $reason",
                'Nous espérons vous régaler une prochaine fois !',
            ],
            ['label' => 'Découvrir nos menus', 'url' => $this->url('/menus')],
            ['À très bientôt,', 'Julie et José, Vite & Gourmand'],
        );
    }

    /**
     * Matériel prêté à restituer : 10 jours ouvrés, sinon 600 € de frais (conditions générales de vente).
     *
     * @param array{email: string, firstName: string, lastName: string} $customer
     */
    public function equipmentReturn(array $customer, string $orderNumber): Message
    {
        return $this->message(
            $customer,
            "Restitution du matériel prêté (commande $orderNumber)",
            [
                sprintf('Bonjour %s,', $customer['firstName']),
                "Votre commande $orderNumber a été livrée avec du matériel prêté par nos soins.",
                sprintf(
                    'Merci de nous contacter pour organiser sa restitution. Si le matériel n\'est pas restitué sous %d jours ouvrés, des frais de %d € vous seront facturés, comme le prévoient nos conditions générales de vente.',
                    self::EQUIPMENT_RETURN_DAYS,
                    self::EQUIPMENT_FEE
                ),
                'Pour convenir d\'un rendez-vous : 05 56 00 00 00 ou contact@vite-gourmand.test.',
            ],
            ['label' => 'Lire les conditions générales de vente', 'url' => $this->url('/cgv')],
            ['Merci de votre confiance,', 'Julie et José, Vite & Gourmand'],
        );
    }

    /**
     * Commande terminée : invitation à donner son avis depuis la commande.
     *
     * @param array{email: string, firstName: string, lastName: string} $customer
     */
    public function reviewInvitation(array $customer, string $orderNumber, int $orderId): Message
    {
        return $this->message(
            $customer,
            "Votre avis sur la commande $orderNumber",
            [
                sprintf('Bonjour %s,', $customer['firstName']),
                "Votre commande $orderNumber est terminée. Merci de nous avoir fait confiance !",
                'Connectez-vous à votre espace pour donner votre avis : une note de 1 à 5 et quelques mots sur la prestation. Votre retour nous aide à progresser et guide nos futurs clients.',
            ],
            ['label' => 'Donner mon avis', 'url' => $this->url('/mon-espace/commande/' . $orderId)],
            ['À très bientôt,', 'Julie et José, Vite & Gourmand'],
        );
    }

    /**
     * Compte employé créé par l'administrateur. Le mot de passe n'est volontairement pas communiqué :
     * l'employé doit le demander à l'administrateur.
     *
     * @param array{email: string, firstName: string, lastName: string} $employee
     */
    public function employeeAccountCreated(array $employee): Message
    {
        return $this->message(
            $employee,
            'Votre compte employé Vite & Gourmand',
            [
                sprintf('Bonjour %s,', $employee['firstName']),
                'Un compte employé vient d\'être créé pour vous sur le site Vite & Gourmand.',
                sprintf('Votre identifiant de connexion est votre adresse e-mail : %s.', $employee['email']),
                'Pour des raisons de sécurité, votre mot de passe ne figure pas dans ce message : rapprochez-vous de l\'administrateur pour l\'obtenir.',
            ],
            ['label' => 'Se connecter', 'url' => $this->url('/connexion')],
            ['Bienvenue dans l\'équipe !', 'José, Vite & Gourmand'],
        );
    }

    /**
     * Message envoyé depuis le formulaire de contact, adressé à l'entreprise.
     * « Répondre » écrit directement au visiteur (adresse de réponse).
     */
    public function contactMessage(string $companyEmail, string $visitorEmail, string $title, string $body): Message
    {
        $replyUrl = 'mailto:' . $visitorEmail . '?subject=' . rawurlencode('Re : ' . $title);

        return $this->message(
            ['email' => $companyEmail, 'firstName' => 'Vite & Gourmand', 'lastName' => ''],
            'Contact : ' . $title,
            [
                'Nouveau message reçu depuis le formulaire de contact du site.',
                $body,
            ],
            ['label' => 'Répondre', 'url' => $replyUrl],
            ['Pensez à répondre sous 48 heures.'],
            [['Adresse e-mail', $visitorEmail], ['Titre', $title]],
            $visitorEmail,
        );
    }

    private function url(string $path): string
    {
        return rtrim($this->appUrl, '/') . '/#' . $path;
    }

    /**
     * @param array{email: string, firstName: string, lastName: string} $user
     * @param list<string> $paragraphs
     * @param array{label: string, url: string} $button
     * @param list<string> $footer
     * @param list<array{string, string}> $details tableau récapitulatif facultatif (libellé, valeur)
     * @param string|null $replyTo adresse de réponse (sinon : l'adresse d'expédition du site)
     */
    private function message(array $user, string $subject, array $paragraphs, array $button, array $footer, array $details = [], ?string $replyTo = null): Message
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $htmlParagraphs = implode('', array_map(
            static fn (string $paragraph): string => '<p style="margin:0 0 16px">' . nl2br($e($paragraph), false) . '</p>',
            $paragraphs
        ));
        $htmlFooter = implode('<br>', array_map($e, $footer));
        $htmlDetails = $details === [] ? '' : '<table role="presentation" style="width:100%;margin:8px 0 16px;border-collapse:collapse">'
            . implode('', array_map(
                static fn (array $row): string => '<tr><td style="padding:6px 8px 6px 0;border-bottom:1px solid #e5e1d6;color:#5c645c">'
                    . $e($row[0]) . '</td><td style="padding:6px 0;border-bottom:1px solid #e5e1d6;text-align:right;font-weight:bold">'
                    . $e($row[1]) . '</td></tr>',
                $details
            ))
            . '</table>';

        $html = <<<HTML
            <!doctype html>
            <html lang="fr">
            <body style="margin:0;padding:24px;background:#f7f4ed;font-family:Arial,sans-serif;color:#25372e;line-height:1.5">
              <div style="max-width:560px;margin:0 auto;padding:32px;background:#ffffff;border-radius:12px">
                <p style="margin:0 0 24px;font-size:20px;font-weight:bold;color:#354c3b">Vite &amp; Gourmand</p>
                {$htmlParagraphs}
                {$htmlDetails}
                <p style="margin:24px 0">
                  <a href="{$e($button['url'])}" style="display:inline-block;padding:12px 20px;background:#354c3b;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold">{$e($button['label'])}</a>
                </p>
                <p style="margin:0 0 16px;font-size:14px;color:#5c645c">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>{$e($button['url'])}</p>
                <p style="margin:24px 0 0">{$htmlFooter}</p>
              </div>
              <p style="max-width:560px;margin:16px auto 0;font-size:12px;color:#5c645c;text-align:center">{$e(self::DEMO_NOTICE)}</p>
            </body>
            </html>
            HTML;

        $textDetails = implode("\n", array_map(static fn (array $row): string => "- {$row[0]} : {$row[1]}", $details));
        $text = implode("\n\n", array_filter([
            ...$paragraphs,
            $textDetails,
            $button['label'] . ' : ' . $button['url'],
            implode("\n", $footer),
        ]));

        return new Message(
            $user['email'],
            trim($user['firstName'] . ' ' . $user['lastName']),
            $subject,
            $html,
            $text . "\n\n" . self::DEMO_NOTICE,
            $replyTo,
        );
    }
}
