<?php
// Browse page data API and fallback page route.

require_once dirname(__DIR__) . '/database/db.php';

$morePets = [
    [
        'name' => 'Bella',
        'type' => 'Cat',
        'img' => 'images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg',
        'location' => 'Manila',
        'breed' => 'Puspin (Pusang Pinoy)',
        'age' => 'Kitten',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Polly',
        'type' => 'Cat',
        'img' => 'images/Cats/Calico - Tortoiseshell/Polly/calico-kitten-mosaic.jpg',
        'location' => 'Quezon City',
        'breed' => 'Calico / Tortoiseshell',
        'age' => 'Kitten',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Marley',
        'type' => 'Dog',
        'img' => 'images/Dogs/Pug - French Bulldog/Marley/frenchies-are-worth-the-hype-v0-9k6pc37bhu9e1.jpg',
        'location' => 'Cebu City',
        'breed' => 'Pug / French Bulldog',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Casper',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/New Zealand White/Casper/i-just-found-this-group-here-is-my-new-zealand-white-rabbit-v0-566qyn8vjm0c1.jpg',
        'location' => 'Davao City',
        'breed' => 'New Zealand White Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'white',
        'size' => 'large',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Maleficent',
        'type' => 'Dog',
        'img' => 'images/Dogs/Shih Tzu - Shih Tzu Mix/Maleficent/shih-tzu-mix-v0-1ovdk24io0gg1.jpg',
        'location' => 'Baguio',
        'breed' => 'Shih Tzu / Shih Tzu Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Pearl',
        'type' => 'Cat',
        'img' => 'images/Cats/Domestic Long Hair/Pearl/domestic-longhair-v0-1bm0lsouyg9g1.jpg',
        'location' => 'Iloilo City',
        'breed' => 'Domestic Long Hair',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'white',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Danny',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Dutch Rabbit/Danny/IMG_5545.jpeg',
        'location' => 'Cagayan de Oro',
        'breed' => 'Dutch Rabbit',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Ellie',
        'type' => 'Dog',
        'img' => 'images/Dogs/Aspin/Ellie/aspin-breed-v0-bgr9yitmad1d1.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Aspin (Asong Pinoy)',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Kitty',
        'type' => 'Cat',
        'img' => 'images/Cats/Puspin/Kitty/2ed5a3da-39ea-4575-bd74-2943d4910b76.jpg',
        'location' => 'Sedalia, MO',
        'breed' => 'Puspin (Pusang Pinoy)',
        'age' => 'Kitten',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Des',
        'type' => 'Cat',
        'img' => 'images/Cats/Calico - Tortoiseshell/Des/calico-pattern-example.jpg',
        'location' => 'Green Ridge, MO',
        'breed' => 'Calico / Tortoiseshell',
        'age' => 'Old',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Luna',
        'type' => 'Dog',
        'img' => 'images/Dogs/Pug - French Bulldog/Luna/first-frenchie-pug-mix-v0-c0ha6cjuzlce1.jpg',
        'location' => 'Warrensburg, MO',
        'breed' => 'Pug / French Bulldog',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'black',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Sophie',
        'type' => 'Dog',
        'img' => 'images/Dogs/Shih Tzu - Shih Tzu Mix/Sophie/mixed-breed-or-full-shih-tzu-v0-dzftnvhm1mpd1.jpg',
        'location' => 'Lee’s Summit, MO',
        'breed' => 'Shih Tzu / Shih Tzu Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Shadow',
        'type' => 'Cat',
        'img' => 'images/Cats/Domestic Long Hair/Shadow/images (1).jpg',
        'location' => 'Manila',
        'breed' => 'Domestic Long Hair',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'black',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Nala',
        'type' => 'Dog',
        'img' => 'images/Dogs/Aspin/Nala/ipagmayabang-ko-lang-ang-magkapatid-na-aspin-ko-ampopogi-eh-v0-1887fi15g7jf1.jpg',
        'location' => 'Quezon City',
        'breed' => 'Aspin (Asong Pinoy)',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Lily',
        'type' => 'Cat',
        'img' => 'images/Cats/Puspin/Lily/81d80577-a8ef-43c9-8a11-627c5b08b2ba.jpg',
        'location' => 'Cebu City',
        'breed' => 'Puspin (Pusang Pinoy)',
        'age' => '(2-4 Years Old)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Cookie',
        'type' => 'Cat',
        'img' => 'images/Cats/Calico - Tortoiseshell/Cookie/Screen-Shot-2019-05-12-at-11.10.28-PM.png',
        'location' => 'Davao City',
        'breed' => 'Calico / Tortoiseshell',
        'age' => 'Kitten',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Misty',
        'type' => 'Dog',
        'img' => 'images/Dogs/Pug - French Bulldog/Misty/what-color-is-my-frenchie-technically-considered-to-be-v0-bzb2zdcz81wh1.jpg',
        'location' => 'Baguio',
        'breed' => 'Pug / French Bulldog',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Fluffy',
        'type' => 'Dog',
        'img' => 'images/Dogs/Shih Tzu - Shih Tzu Mix/Fluffy/what-do-you-think-he-might-be-mixed-with-v0-8fk53k9cnnoc1.jpg',
        'location' => 'Iloilo City',
        'breed' => 'Shih Tzu / Shih Tzu Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Cinnamon',
        'type' => 'Cat',
        'img' => 'images/Cats/Domestic Long Hair/Cinnamon/80bcc2074967c77551143d1189c4aafd.jpg',
        'location' => 'Cagayan de Oro',
        'breed' => 'Domestic Long Hair',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Mary',
        'type' => 'Dog',
        'img' => 'images/Dogs/Aspin/Mary/103118815_3251143828270612_7380936319192119132_n.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Aspin (Asong Pinoy)',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Snow',
        'type' => 'Cat',
        'img' => 'images/Cats/Siamese Mix/Snow/0jkuy2asmb6b1.jpg',
        'location' => 'Sedalia, MO',
        'breed' => 'Siamese Mix',
        'age' => 'Kitten',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'white',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Kiki',
        'type' => 'Cat',
        'img' => 'images/Cats/Siamese Mix/Kiki/is-she-siamese-or-mixed-breed-v0-0k10xmuzu8id1.jpg',
        'location' => 'Green Ridge, MO',
        'breed' => 'Siamese Mix',
        'age' => '(2-3 Years Old)',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Lucy',
        'type' => 'Dog',
        'img' => 'images/Dogs/Pug - French Bulldog/Lucy/just-wanted-to-show-off-our-new-family-addition-reddit-i-v0-48hnpdqlkzvh1.jpg',
        'location' => 'Warrensburg, MO',
        'breed' => 'Pug / French Bulldog',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Zoey',
        'type' => 'Dog',
        'img' => 'images/Dogs/Shih Tzu - Shih Tzu Mix/Zoey/our-newly-adopted-pup-v0-j4a9rh7jftyh1.jpeg',
        'location' => 'Lee’s Summit, MO',
        'breed' => 'Shih Tzu / Shih Tzu Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Minnie',
        'type' => 'Cat',
        'img' => 'images/Cats/Domestic Long Hair/Minnie/cr00ofwxfjv91.jpg',
        'location' => 'Manila',
        'breed' => 'Domestic Long Hair',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Pixie',
        'type' => 'Dog',
        'img' => 'images/Dogs/Aspin/Pixie/he-knows-hes-handsome-v0-aigbh09b2hph1.jpg',
        'location' => 'Quezon City',
        'breed' => 'Aspin (Asong Pinoy)',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Sam',
        'type' => 'Cat',
        'img' => 'images/Cats/Puspin/Sam/help-wanted-missing-black-puspin-cat-in-pasig-city-v0-a79de5gy12wh1.jpg',
        'location' => 'Cebu City',
        'breed' => 'Puspin (Pusang Pinoy)',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'black',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Yenyen',
        'type' => 'Cat',
        'img' => 'images/Cats/Persian - Persian Mix/Yinyin/hi-im-almost-a-new-persian-owner-were-on-a-trial-run-to-see-v0-1pr0of7widw81.jpg',
        'location' => 'Davao City',
        'breed' => 'Persian / Persian Mix',
        'age' => 'Old',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'white',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Toffee',
        'type' => 'Dog',
        'img' => 'images/Dogs/Pug - French Bulldog/Toffee/i-never-thought-i-would-have-gotten-a-pug-but-here-we-are-v0-4t4tq1lnt3xc1.jpg',
        'location' => 'Baguio',
        'breed' => 'Pug / French Bulldog',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Molly',
        'type' => 'Dog',
        'img' => 'images/Dogs/Shih Tzu - Shih Tzu Mix/Molly/do-you-think-my-shih-tzu-is-a-mix-of-any-other-breeds-v0-ga7ld0x0bqgf1.jpg',
        'location' => 'Iloilo City',
        'breed' => 'Shih Tzu / Shih Tzu Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Cleo',
        'type' => 'Cat',
        'img' => 'images/Cats/Domestic Long Hair/Cleo/e94cf64426658de2e5ccf3642f9bd0f8.jpg',
        'location' => 'Cagayan de Oro',
        'breed' => 'Domestic Long Hair',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'black',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Chase',
        'type' => 'Dog',
        'img' => 'images/Dogs/Aspin/Chase/ang-hirap-nila-kuhanan-ng-picture-v0-bg3yxzly2ulh1.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Aspin (Asong Pinoy)',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Stefan',
        'type' => 'Cat',
        'img' => 'images/Cats/Siamese Mix/Stefan/can-cats-look-like-this-without-having-siamese-in-their-v0-ajdau9jhtjbd1.jpg',
        'location' => 'Sedalia, MO',
        'breed' => 'Siamese Mix',
        'age' => '4 Years Old',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Zyn',
        'type' => 'Cat',
        'img' => 'images/Cats/Siamese Mix/Zyn/is-my-kitten-siamese-mixed-v0-9iqgk7di3wle1.jpeg',
        'location' => 'Green Ridge, MO',
        'breed' => 'Siamese Mix',
        'age' => '3 Years Old',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Ginger',
        'type' => 'Dog',
        'img' => 'images/Dogs/Chihuahua - Chihuahua Mix/Ginger/remembering-bella-my-forever-best-friend-9-11-2011-3-20-2026-v0-a0sgrho9k4yh1.jpeg',
        'location' => 'Warrensburg, MO',
        'breed' => 'Chihuahua / Chihuahua Mix',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Ferscia',
        'type' => 'Dog',
        'img' => 'images/Dogs/Chihuahua - Chihuahua Mix/Ferscia/buhlkg923wyh1.jpeg',
        'location' => 'Lee’s Summit, MO',
        'breed' => 'Chihuahua / Chihuahua Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Mimi',
        'type' => 'Cat',
        'img' => 'images/Cats/Persian - Persian Mix/Mimi/f17ibfdalvf41.jpg',
        'location' => 'Manila',
        'breed' => 'Persian / Persian Mix',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'white',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Winter',
        'type' => 'Dog',
        'img' => 'images/Dogs/Chihuahua - Chihuahua Mix/Winter/next-week-i-get-this-little-angel-and-i-can-hardly-wait-he-v0-dq4c4xokvnia1.jpg',
        'location' => 'Quezon City',
        'breed' => 'Chihuahua / Chihuahua Mix',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Fery',
        'type' => 'Cat',
        'img' => 'images/Cats/Persian - Persian Mix/Fery/just-wanted-to-share-our-persian-xs-v0-ra1tc3s637rd1.jpg',
        'location' => 'Cebu City',
        'breed' => 'Persian / Persian Mix',
        'age' => '2 Years Old',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'white',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Vinz',
        'type' => 'Cat',
        'img' => 'images/Cats/Siamese Mix/Vinz/can-my-cat-be-a-half-siamese-she-looks-like-a-full-siamese-v0-2rznundapd1d1.jpg',
        'location' => 'Davao City',
        'breed' => 'Siamese Mix',
        'age' => '(1-4 Years Old)',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Solar',
        'type' => 'Cat',
        'img' => 'images/Cats/Persian - Persian Mix/Solar/ju7t3fboq43f1.jpg',
        'location' => 'Baguio',
        'breed' => 'Persian / Persian Mix',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'white',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Owi',
        'type' => 'Cat',
        'img' => 'images/Cats/Puspin/Owi/lost-my-first-puspin-cat-today-v0-5ky958mha7og1.jpg',
        'location' => 'Iloilo City',
        'breed' => 'Puspin (Pusang Pinoy)',
        'age' => '1 Year Old',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Jen',
        'type' => 'Cat',
        'img' => 'images/Cats/Calico - Tortoiseshell/Jen/CalicoCat.jpg',
        'location' => 'Cagayan de Oro',
        'breed' => 'Calico / Tortoiseshell',
        'age' => '(4-7 Years Old)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Nightmare',
        'type' => 'Dog',
        'img' => 'images/Dogs/Chihuahua - Chihuahua Mix/Nightmare/found-black-chihuahua-v0-5jhtpyi36uz51.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Chihuahua / Chihuahua Mix',
        'age' => '(3-8 Years Old)',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'black',
        'size' => 'small',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Orange',
        'type' => 'Cat',
        'img' => 'images/Cats/Persian - Persian Mix/Orange/is-this-beautiful-boy-a-persian-v0-503ne22skq1c1.jpg',
        'location' => 'Sedalia, MO',
        'breed' => 'Persian / Persian Mix',
        'age' => '(3-8 years)',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Stella',
        'type' => 'Cat',
        'img' => 'images/Cats/Calico - Tortoiseshell/Stella/Closeup-portrait-of-old-calico-cat-lying-down-by-kitchen-on-tiled-floor-in-home-Kristi-Blokhin-Shutterstock.jpg',
        'location' => 'Green Ridge, MO',
        'breed' => 'Calico / Tortoiseshell',
        'age' => '5 Years Old',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['cat', 'dog']
    ],
    [
        'name' => 'Coco',
        'type' => 'Dog',
        'img' => 'images/Dogs/Beagle - Beagle Mix/Coco/beagle-pups-are-the-cutest-v0-1kxwyuem6pie1.jpg',
        'location' => 'Warrensburg, MO',
        'breed' => 'Beagle / Beagle Mix',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Daisy',
        'type' => 'Dog',
        'img' => 'images/Dogs/Beagle - Beagle Mix/Daisy/happy-16th-birthday-v0-jg0e0itorvyh1.png',
        'location' => 'Lee’s Summit, MO',
        'breed' => 'Beagle / Beagle Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Oreo',
        'type' => 'Dog',
        'img' => 'images/Dogs/Beagle - Beagle Mix/Oreo/beagle-puppy-advice-v0-52p0ywgqrvzf1.jpg',
        'location' => 'Manila',
        'breed' => 'Beagle / Beagle Mix',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Willow',
        'type' => 'Dog',
        'img' => 'images/Dogs/Beagle - Beagle Mix/Willow/one-month-today-with-bandit-v0-5c384k98ysxh1.jpeg',
        'location' => 'Quezon City',
        'breed' => 'Beagle / Beagle Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Bambi',
        'type' => 'Dog',
        'img' => 'images/Dogs/Beagle - Beagle Mix/Bambi/meet-banshee-v0-5an48purhtvh1.jpg',
        'location' => 'Cebu City',
        'breed' => 'Beagle / Beagle Mix',
        'age' => 'Puppy',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['dog', 'cat', 'children']
    ],
    [
        'name' => 'Bobs',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Californian Rabbit Mix/Bobs/what-breed-is-she-v0-1hboly50y28h1.jpg',
        'location' => 'Davao City',
        'breed' => 'Californian Rabbit Mix',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'large',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Pennu',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Dutch Rabbit/Pennu/IMG_1566.jpg',
        'location' => 'Baguio',
        'breed' => 'Dutch Rabbit',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Nakba',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Holland Lop - Lop Mix/Nakba/just-adopted-a-holland-lop-his-name-is-honey-v0-4uhwd2o5ftjd1.jpg',
        'location' => 'Iloilo City',
        'breed' => 'Holland Lop / Lop Mix',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Jasper',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/New Zealand White/Jasper/breed-id-ive-been-assuming-new-zealand-v0-1jfkg9aao1og1.png',
        'location' => 'Cagayan de Oro',
        'breed' => 'New Zealand White Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'white',
        'size' => 'large',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Mango',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Lionhead - Lionhead Mix/Mango/how-do-you-groom-your-lionhead-v0-4gkc61uo68nc1.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Lionhead / Lionhead Mix',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Ruby',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Californian Rabbit Mix/Ruby/himalayan-or-californian-rabbit-v0-75mu7v14amzg1.jpg',
        'location' => 'Sedalia, MO',
        'breed' => 'Californian Rabbit Mix',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'large',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Pipe',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Dutch Rabbit/Pipe/Picture/1000099812.jpg',
        'location' => 'Green Ridge, MO',
        'breed' => 'Dutch Rabbit',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'medium',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Cinna',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Holland Lop - Lop Mix/Cinna/holland-lop-or-mini-lop-v0-0jk2dsa6677f1.jpg',
        'location' => 'Warrensburg, MO',
        'breed' => 'Holland Lop / Lop Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Louie',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/New Zealand White/Louie/are-these-bunnies-new-zealand-whites-help-with-rescued-v0-mc19w579znk91.jpg',
        'location' => 'Lee’s Summit, MO',
        'breed' => 'New Zealand White Mix',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'white',
        'size' => 'large',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Olive',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Lionhead - Lionhead Mix/Olive/etvjfs7uu1ee1.jpg',
        'location' => 'Manila',
        'breed' => 'Lionhead / Lionhead Mix',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Polca',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Californian Rabbit Mix/Polca/himalayan-or-californian-or-something-else-v0-4vtop43299591.jpg',
        'location' => 'Quezon City',
        'breed' => 'Californian Rabbit Mix',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'large',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Bubble',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Lionhead - Lionhead Mix/Bubble/lionheads-are-the-best-v0-7q75evg84edg1.jpg',
        'location' => 'Cebu City',
        'breed' => 'Lionhead / Lionhead Mix',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Marshal',
        'type' => 'Rabbit',
        'img' => 'images/Rabbits/Holland Lop - Lop Mix/Marshal/my-holland-lop-is-so-small-v0-25sakzbd41je1.jpg',
        'location' => 'Davao City',
        'breed' => 'Holland Lop / Lop Mix',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['rabbit', 'children']
    ],
    [
        'name' => 'Latte',
        'type' => 'Bird',
        'img' => 'images/Birds/Cockatiel/Latte/1y0xdf1bt6zh1.jpeg',
        'location' => 'Baguio',
        'breed' => 'Cockatiel',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Chai',
        'type' => 'Bird',
        'img' => 'images/Birds/African Lovebird/Chai/dont-trust-this-cuteness-shes-pure-evil-im-a-new-lovebird-v0-0v8qst5892m81.jpg',
        'location' => 'Iloilo City',
        'breed' => 'African Lovebird',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Merry',
        'type' => 'Bird',
        'img' => 'images/Birds/Eurasian Tree Sparrow/Merry/some-juvenile-eurasian-tree-sparrows-some-others-i-saw-today-v0-cf40by35g4ye1.jpg',
        'location' => 'Cagayan de Oro',
        'breed' => 'Eurasian Tree Sparrow (Maya)',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Ducky',
        'type' => 'Bird',
        'img' => 'images/Birds/Green-cheeked Conure/Ducky/looking-to-rehome-my-precious-green-cheek-conure-details-in-v0-ck2gb22m81ba1.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Green-cheeked Conure',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Abby',
        'type' => 'Bird',
        'img' => 'images/Birds/Budgerigar (Budgie)/Abby/unexpectedly-adopted-my-first-budgie-looking-for-advice-v0-gfcakpd2ywn91.jpg',
        'location' => 'Sedalia, MO',
        'breed' => 'Budgerigar (Budgie)',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Mebo',
        'type' => 'Bird',
        'img' => 'images/Birds/Cockatiel/Mebo/are-my-cockatiels-male-or-female-v0-b1x8zdcmr7zh1.jpeg',
        'location' => 'Green Ridge, MO',
        'breed' => 'Cockatiel',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Nolla',
        'type' => 'Bird',
        'img' => 'images/Birds/African Lovebird/Nolla/my-beautiful-lovebird-v0-3wereoeb6qog1.jpg',
        'location' => 'Warrensburg, MO',
        'breed' => 'African Lovebird',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Oliver',
        'type' => 'Bird',
        'img' => 'images/Birds/Eurasian Tree Sparrow/Oliver/eurasian-tree-sparrow-v0-435siu8fusnc1.jpg',
        'location' => 'Lee’s Summit, MO',
        'breed' => 'Eurasian Tree Sparrow (Maya)',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Nona',
        'type' => 'Bird',
        'img' => 'images/Birds/Green-cheeked Conure/Nona/lost-my-10-year-old-green-cheek-conure-v0-bzhv3ah6bdse1.jpg',
        'location' => 'Manila',
        'breed' => 'Green-cheeked Conure',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Matcha',
        'type' => 'Bird',
        'img' => 'images/Birds/Budgerigar (Budgie)/Matcha/i-just-got-this-new-budgie-and-was-told-it-was-a-female-but-v0-fy4gu8uq2a281.jpg',
        'location' => 'Quezon City',
        'breed' => 'Budgerigar (Budgie)',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Sonny',
        'type' => 'Bird',
        'img' => 'images/Birds/Cockatiel/Sonny/here-to-demand-attention-again-v0-6wh8cjj8o7zh1.jpeg',
        'location' => 'Cebu City',
        'breed' => 'Cockatiel',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Dada',
        'type' => 'Bird',
        'img' => 'images/Birds/African Lovebird/Dada/new-love-bird-anyone-can-tell-me-which-species-would-love-v0-0i3kf338vnse1.jpg',
        'location' => 'Davao City',
        'breed' => 'African Lovebird',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Nana',
        'type' => 'Bird',
        'img' => 'images/Birds/Green-cheeked Conure/Nana/rehoming-my-green-cheeked-conure-v0-2kjnraboy9eh1.jpg',
        'location' => 'Baguio',
        'breed' => 'Green-cheeked Conure',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Water',
        'type' => 'Bird',
        'img' => 'images/Birds/Budgerigar (Budgie)/Water/goodbye-nimbus-v0-0elkewdxb3zh1.jpeg',
        'location' => 'Iloilo City',
        'breed' => 'Budgerigar (Budgie)',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'mixed',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Shine',
        'type' => 'Bird',
        'img' => 'images/Birds/Eurasian Tree Sparrow/Shine/eurasian-tree-sparrow-v0-4d8bpuqlmwlc1.jpg',
        'location' => 'Cagayan de Oro',
        'breed' => 'Eurasian Tree Sparrow (Maya)',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['bird']
    ],
    [
        'name' => 'Peanut',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Syrian Hamster/Peanut/which-type-of-syrian-hamster-v0-h7t1cd2i85ag1.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Syrian Hamster',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Mochi',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Winter White Dwarf Hamster/Mochi/is-she-a-winter-white-or-a-campbell-v0-61btcmdarrzb1.jpg',
        'location' => 'Sedalia, MO',
        'breed' => 'Winter White Dwarf Hamster',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'white',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Biscuit',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Campbell_s Dwarf Hamster/Biscuit/what-type-of-dwarf-hamster-is-this-v0-7zrovh3cupzf1.jpg',
        'location' => 'Green Ridge, MO',
        'breed' => 'Campbell\'s Dwarf Hamster',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Hazel',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Roborovski Dwarf Hamster/Hazel/ancient-2-5-year-old-robo-with-tumor-v0-is2e5v2xm92d1.jpg',
        'location' => 'Warrensburg, MO',
        'breed' => 'Roborovski Dwarf Hamster',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Pebble',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Chinese Hamster/Pebble/chinese-dwarf-appreciation-post-v0-2h8qhi73xufe1.jpg',
        'location' => 'Lee’s Summit, MO',
        'breed' => 'Chinese Hamster',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Tater',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Syrian Hamster/Tater/syrians-or-dwarfs-v0-bl15uvr0sdgd1.jpg',
        'location' => 'Manila',
        'breed' => 'Syrian Hamster',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Nutmeg',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Winter White Dwarf Hamster/Nutmeg/new-to-hamsters-need-help-i-got-a-winter-white-dwarf-v0-3e18v2rli6891.jpg',
        'location' => 'Quezon City',
        'breed' => 'Winter White Dwarf Hamster',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Male',
        'color' => 'white',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Sesame',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Campbell_s Dwarf Hamster/Sesame/does-anyone-know-what-kind-of-my-dwarf-my-ham-is-v0-aw2s6fyce48f1.jpg',
        'location' => 'Cebu City',
        'breed' => 'Campbell\'s Dwarf Hamster',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Churro',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Roborovski Dwarf Hamster/Churro/the-tiniest-of-babies-is-she-a-russian-dwarf-like-i-was-told-v0-bf08oxe3ajt81.jpg',
        'location' => 'Davao City',
        'breed' => 'Roborovski Dwarf Hamster',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Kiwi',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Chinese Hamster/Kiwi/never-seen-a-white-chinese-dwarf-hamster-until-today-she-is-v0-1gmrodlu6on91.jpg',
        'location' => 'Baguio',
        'breed' => 'Chinese Hamster',
        'age' => 'Young',
        'lifeStage' => 'Young',
        'gender' => 'Female',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Gizmo',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Syrian Hamster/Gizmo/my-big-fat-syrian-hamster-v0-23wlps2tmd8b1.jpg',
        'location' => 'Iloilo City',
        'breed' => 'Syrian Hamster',
        'age' => 'Baby',
        'lifeStage' => 'Baby / Juvenile',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Dumpling',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Winter White Dwarf Hamster/Dumpling/is-my-russian-dwarf-hybrid-hamster-more-winter-white-v0-2d3srl8rcnzc1.jpg',
        'location' => 'Cagayan de Oro',
        'breed' => 'Winter White Dwarf Hamster',
        'age' => 'Adult',
        'lifeStage' => 'Adult',
        'gender' => 'Female',
        'color' => 'white',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ],
    [
        'name' => 'Acorn',
        'type' => 'Hamster',
        'img' => 'images/Hamster/Campbell_s Dwarf Hamster/Acorn/would-anyone-be-able-to-tell-me-what-kind-of-hamster-my-v0-197rfvjg5qkb1.jpg',
        'location' => 'Austin, TX',
        'breed' => 'Campbell\'s Dwarf Hamster',
        'age' => 'Senior',
        'lifeStage' => 'Senior',
        'gender' => 'Male',
        'color' => 'brown',
        'size' => 'small',
        'goodWith' => ['children', 'hamster']
    ]
];

$philippinePetLocations = [
    'Manila',
    'Quezon City',
    'Cebu City',
    'Davao City',
    'Baguio',
    'Iloilo City',
    'Cagayan de Oro',
    'Bacolod',
];
$nextPhilippineLocation = 0;
$normalizePetLocation = static function ($location) use ($philippinePetLocations, &$nextPhilippineLocation) {
    $location = is_string($location) ? trim($location) : '';
    if (in_array($location, $philippinePetLocations, true)) {
        return $location;
    }
    $location = $philippinePetLocations[$nextPhilippineLocation % count($philippinePetLocations)];
    $nextPhilippineLocation++;
    return $location;
};
foreach ($morePets as &$pet) {
    $pet['location'] = $normalizePetLocation($pet['location'] ?? '');
}
unset($pet);

if (!function_exists('getAvailablePetImagePaths')) {
function getAvailablePetImagePaths() {
    $availablePetImagePaths = [];
    $photosRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'photos';
    $dirs = [
        $photosRoot . DIRECTORY_SEPARATOR . 'images',
        $photosRoot . DIRECTORY_SEPARATOR . 'BROWSE PAGE',
        $photosRoot . DIRECTORY_SEPARATOR . 'extra phto',
        $photosRoot . DIRECTORY_SEPARATOR . 'cats',
        $photosRoot . DIRECTORY_SEPARATOR . 'dogs',
    ];
    foreach ($dirs as $petImageDirectory) {
        if (!is_dir($petImageDirectory)) {
            continue;
        }
        $imageFiles = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($petImageDirectory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($imageFiles as $imageFile) {
            if (!$imageFile->isFile() || !in_array(strtolower($imageFile->getExtension()), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
                continue;
            }

            $relativePath = substr($imageFile->getPathname(), strlen($photosRoot) + 1);
            $availablePetImagePaths[] = '../photos/' . implode('/', array_map(
                'rawurlencode',
                explode(DIRECTORY_SEPARATOR, $relativePath)
            ));
        }
    }
    return $availablePetImagePaths;
}
}

if (defined('ADOPTLY_PET_DATA_ONLY') && ADOPTLY_PET_DATA_ONLY === true) {
    return;
}

// API endpoint requested by Browse_page.html.
// API endpoint to return list of pet names adopted by verified users
if (isset($_GET['action']) && $_GET['action'] === 'get_adopted_pets') {
    $adoptedList = function_exists('db_get_adopted_pet_names') ? db_get_adopted_pet_names() : [];
    header('Content-Type: application/json');
    echo json_encode(['adopted' => $adoptedList], JSON_UNESCAPED_SLASHES);
    exit;
}

// API endpoint requested by Browse_page.html.
if (isset($_GET['action']) && $_GET['action'] === 'get_pets') {
    $availableImages = getAvailablePetImagePaths();
    $pets = $morePets;
    foreach ($pets as &$pet) {
        $pet['status'] = 'available';
    }
    unset($pet);

    // Connect to database to include admin-added or updated listings
    try {
        $dbPets = db_get_all_pet_listings();
        $nameIndex = [];
        foreach ($pets as $k => $p) {
            $nameIndex[strtolower(trim($p['name']))] = $k;
        }
        foreach ($dbPets as $dbp) {
            $dbName = trim($dbp['name'] ?? '');
            if ($dbName === '') continue;
            $dbNameLower = strtolower($dbName);
            $entry = [
                'name' => $dbp['name'],
                'type' => $dbp['type'] ?? 'Dog',
                'img' => preg_replace('/^(?:\.\.\/)*photos\//', '', $dbp['photo'] ?: 'images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'),
                'location' => $normalizePetLocation($dbp['location'] ?? ''),
                'breed' => $dbp['breed'] ?: 'Mixed Breed',
                'age' => $dbp['age'] ?: 'Adult',
                'gender' => $dbp['gender'] ?: 'Female',
                'color' => !empty($dbp['color']) ? $dbp['color'] : (isset($nameIndex[$dbNameLower]) ? ($pets[$nameIndex[$dbNameLower]]['color'] ?? 'mixed') : 'mixed'),
                'size' => isset($nameIndex[$dbNameLower]) && !empty($pets[$nameIndex[$dbNameLower]]['size']) ? $pets[$nameIndex[$dbNameLower]]['size'] : (!empty($dbp['size']) ? $dbp['size'] : 'medium'),
                'status' => strtolower(trim((string)($dbp['status'] ?? 'available'))),
            ];
            $dbGoodWith = $dbp['goodWith'] ?? ($dbp['good_with'] ?? '');
            if (!empty($dbGoodWith)) {
                $goodWithAliases = ['dogs' => 'dog', 'cats' => 'cat', 'birds' => 'bird', 'rabbits' => 'rabbit', 'bunny' => 'rabbit', 'bunnies' => 'rabbit', 'hamsters' => 'hamster', 'none' => 'alone', 'solitary' => 'alone'];
                $goodWithItems = is_array($dbGoodWith) ? $dbGoodWith : preg_split('/[,|]/', (string) $dbGoodWith);
                $goodWithValues = [];
                foreach ($goodWithItems as $goodWithItem) {
                    $goodWithItem = is_scalar($goodWithItem) ? strtolower(trim((string) $goodWithItem)) : '';
                    if ($goodWithItem === '') continue;
                    $goodWithValues[] = $goodWithAliases[$goodWithItem] ?? $goodWithItem;
                }
                $goodWithValues = array_values(array_unique($goodWithValues));
                if ($goodWithValues) {
                    $entry['goodWith'] = $goodWithValues;
                }
            } else {
                $entry['goodWith'] = ['cat', 'dog'];
            }
            if (isset($nameIndex[$dbNameLower])) {
                $idx = $nameIndex[$dbNameLower];
                $pets[$idx] = array_merge($pets[$idx], $entry);
            } else {
                array_unshift($pets, $entry);
                $nameIndex[$dbNameLower] = 0;
            }
        }
    } catch (Throwable $e) {}

    $adoptedPetNames = array_fill_keys(array_map('strtolower', function_exists('db_get_adopted_pet_names') ? db_get_adopted_pet_names() : []), true);
    foreach ($pets as &$pet) {
        if (isset($adoptedPetNames[strtolower(trim($pet['name']))])) {
            $pet['status'] = 'adopted';
        }
    }
    unset($pet);

    // Ensure all available pets come first, and adopted pets are placed at the very end
    $availablePets = [];
    $adoptedPets = [];
    foreach ($pets as $p) {
        if (($p['status'] ?? '') === 'adopted') {
            $adoptedPets[] = $p;
        } else {
            $availablePets[] = $p;
        }
    }
    $pets = array_merge($availablePets, $adoptedPets);

    $availableImageLookup = array_fill_keys(array_map('strtolower', $availableImages), true);
    foreach ($pets as &$pet) {
        $imgClean = preg_replace('/^(?:\.\.\/)*photos\//', '', $pet['img']);
        $imagePath = '../photos/' . implode('/', array_map('rawurlencode', explode('/', $imgClean)));
        if (isset($availableImageLookup[strtolower($imagePath)])) {
            $pet['img'] = $imagePath;
        } else {
            // Fallback resolution using db_resolve_pet_photo if available
            if (function_exists('db_resolve_pet_photo')) {
                $resolved = db_resolve_pet_photo($pet['name'], true, $pet['breed'] ?? null, $pet['type'] ?? null);
                $pet['img'] = $resolved;
            } else {
                $pet['img'] = '../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
            }
        }
    }
    unset($pet);

    // Ensure all available pets come first, and adopted pets are placed at the very end
    $availablePets = [];
    $adoptedPets = [];
    foreach ($pets as $p) {
        if (($p['status'] ?? '') === 'adopted') {
            $adoptedPets[] = $p;
        } else {
            $availablePets[] = $p;
        }
    }
    $pets = array_merge($availablePets, $adoptedPets);

    header('Content-Type: application/json');
    echo json_encode([
        'pets' => $pets,
        'availableImages' => $availableImages
    ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

header('Location: ../Html/Browse_page.html');
exit;