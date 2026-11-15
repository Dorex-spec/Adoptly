<?php
declare(strict_types=1);

/** Escape output for HTML. */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$navLinks = [
    ['label' => 'Browse pets',       'href' => 'Html/Browse_page.html', 'active' => false],
    ['label' => 'Adoption process',  'href' => 'Html/Adoption_process.html', 'active' => false],
    ['label' => 'Donate',            'href' => 'Html/donation.html', 'active' => true],
    ['label' => 'About',             'href' => 'Html/about_us.html', 'active' => false],
];

$statPills = [
    ['class' => 'pill--coral', 'icon' => '✓', 'text' => '100% Goes to Animal Care'],
    ['class' => 'pill--gray',  'icon' => '🛡️', 'text' => 'Tax Deductible Contributions'],
    ['class' => 'pill--gray',  'icon' => '❤️',  'text' => '450+ Pets Saved This Year'],
];

$stories = [
    [
        'number' => '01', 'photo' => "Bella's Photo", 'badge' => '₱4,500 Medical Care Funded',
        'image' => 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg',
        'title' => "Bella's Recovery Journey",
        'text'  => 'Rescued from severe malnutrition, Bella received emergency surgery, vaccinations, and nutritious meals funded entirely by community donations. Today she is healthy, thriving, and ready for adoption.',
        'meta'  => 'Puspin • 2 yrs', 'status' => 'Fully Recovered ✓',
    ],
    [
        'number' => '02', 'photo' => "Marley's Photo", 'badge' => '₱2,500 Shelter & Nutrition Kit',
        'image' => 'photos/images/Dogs/Pug - French Bulldog/Marley/frenchies-are-worth-the-hype-v0-9k6pc37bhu9e1.jpg',
        'title' => "Marley's Second Chance",
        'text'  => 'Rescued from neglect, Marley received vital veterinary care, specialized nutrition, and warm shelter thanks to donor support. Today, this playful and affectionate pup is thriving and ready for a loving forever home.',
        'meta'  => 'Pug / French Bulldog • 3 yrs', 'status' => 'Safe in Foster Care ✓',
    ],
];

$channels = [
    [
        'theme' => 'gcash', 'logo' => 'G', 'name' => 'GCash', 'type' => 'E-Wallet',
        'accountName' => 'Adoptly Animal Welfare Foundation Inc.',
        'numberLabel' => 'Mobile / Account Number',
        'number' => '0917-123-4567', 'numberNote' => '(0917-XXX-ADOPT)',
        'qr' => 'GCash QR Code', 'qrCaption' => 'Scan to Pay via GCash App',
        'qrImage' => 'photos/Donation files/QRCODE.png',
    ],
    [
        'theme' => 'maya', 'logo' => 'M', 'name' => 'Maya / PayMaya', 'type' => 'E-Wallet',
        'accountName' => 'Adoptly Rescue & Care Fund',
        'numberLabel' => 'Mobile / Account Number',
        'number' => '0918-987-6543', 'numberNote' => '(0918-XXX-MAYA)',
        'qr' => 'Maya QR Code', 'qrCaption' => 'Scan to Pay via Maya App',
        'qrImage' => 'photos/Donation files/QRCODE.png',
    ],
    [
        'theme' => 'bdo', 'logo' => 'BDO', 'name' => 'BDO', 'type' => 'Bank Transfer',
        'accountName' => 'Adoptly Animal Foundation Org',
        'numberLabel' => 'Savings Account Number',
        'number' => '0012-3456-7890', 'numberNote' => 'PHP Savings',
        'branch' => 'BDO Ortigas North Branch', 'swift' => 'BNORPHMM',
        'qr' => 'BDO QR Code', 'qrCaption' => 'Scan to Pay via BDO App',
        'qrImage' => 'photos/Donation files/QRCODE.png',
    ],
];

$exploreCards = [
    [
        'image' => 'photos/cat and dog pic.jpg',
        'alt' => 'Adopt a pet', 'tag' => 'Find a Companion', 'title' => 'Start Adopting',
        'text' => 'Explore thousands of verified rescue cats and dogs pets waiting for a loving home.',
        'cta' => 'Browse Pets', 'ctaClass' => 'btn--coral', 'badge' => '14,200+ Available',
    ],
    [
        'image' => 'photos/livingroomwithfamily&pets.avif',
        'alt' => 'Adoption process guide', 'tag' => 'Adoption Pathway', 'title' => 'Learn the Process',
        'text' => 'Follow our simple, transparent 7-step guide to finding and bringing home your perfect companion.',
        'cta' => 'View Adoption Guide', 'ctaClass' => 'btn--glass', 'badge' => '7-Step Guide',
    ],
];

$footerCols = [
    'Help Tabs' => [
        ['Process Overview', 'Html/Adoption_process.html'],
        ['Requirements Check', 'php/requirements.php'],
        ['Adoption Fees', 'Html/Adoption_process.html#fees'],
        ['Adoption FAQ', 'Html/Adoption_process.html#faq'],
        ['Online Application', 'Adoption_process_form.php?new=1'],
    ],
    'Resources' => [
        ['Pet Care Guides', 'Html/Adoption_process.html#faq'],
        ['Foster Program', 'Html/about_us.html'],
        ['Volunteer Network', 'Html/about_us.html'],
        ['Donate to Us', 'Html/donation.html'],
        ['Post-Adoption Support', 'mailto:support@adoptly.org'],
    ],
];

$socials = ['Facebook' => 'f', 'Twitter' => 't', 'Instagram' => 'in', 'LinkedIn' => 'li', 'YouTube' => 'yt'];

/** Newsletter form handling (server-side, no JavaScript). */
$newsletter = ['status' => null, 'email' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['form'] ?? '') === 'newsletter') {
    $email = trim((string) ($_POST['email'] ?? ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        // TODO: store the address or send it to your mailing-list provider here.
        $newsletter['status'] = 'success';
    } else {
        $newsletter['status'] = 'error';
        $newsletter['email']  = $email;
    }
}
