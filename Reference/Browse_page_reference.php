<?php
// Browse page data API and fallback page route.

require_once dirname(__DIR__) . '/database/db.php';

$morePets = [
    ['name' => 'Bella', 'type' => 'Cat', 'img' => 'Cats/Puspin/Bella/7e482b9e-3436-4fc3-8958-6e56a01ed1e6.jpg', 'location' => 'Manila', 'breed' => 'Puspin', 'age' => 'Kitten', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Polly', 'type' => 'Cat', 'img' => 'photos/Cats/Calico - Tortoiseshell/Polly/calico-kitten.png', 'location' => 'Quezon City', 'breed' => 'Calico', 'age' => 'Kitten', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Marley', 'type' => 'Dog', 'img' => 'photos/Dogs/Pug - French Bulldog/Marley/frenchies-are-worth-the-hype-v0-ookwlw6bhu9e1.jpg', 'location' => 'Cebu City', 'breed' => 'Pug / French Bulldog', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Casper', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/New Zealand White/Casper/i-just-found-this-group-here-is-my-new-zealand-white-rabbit-v0-xj6df03xjm0c1.jpg', 'location' => 'Davao City', 'breed' => 'New Zealand White Mix', 'age' => 'Adult', 'gender' => 'Male', 'size' => 'Large', 'color' => 'White', 'goodWith' => ['rabbit']],
    ['name' => 'Maleficent', 'type' => 'Dog', 'img' => 'photos/Dogs/Shih Tzu - Shih Tzu Mix/Maleficent/shih-tzu-mix-v0-1ovdk24io0gg1.jpg', 'location' => 'Baguio', 'breed' => 'Shih Tzu', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Pearl', 'type' => 'Cat', 'img' => 'photos/Cats/Domestic Long Hair/Pearl/images.jpg', 'location' => 'Iloilo City', 'breed' => 'Domestic Long Hair', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'White', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Danny', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Dutch Rabbit/Danny/IMG_5545.jpeg', 'location' => 'Cagayan de Oro', 'breed' => 'Dutch Rabbit', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['rabbit']],
    ['name' => 'Ellie', 'type' => 'Dog', 'img' => 'photos/Dogs/Aspin/Ellie/aspin-breed-v0-bgr9yitmad1d1.jpg', 'location' => 'Bacolod', 'breed' => 'Aspin', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Kitty', 'type' => 'Cat', 'img' => 'photos/Cats/Puspin/Kitty/7caa3bbd-8aa5-48cb-9bb3-3a28df7d7e3c.jpg', 'location' => 'Manila', 'breed' => 'Puspin', 'age' => 'Kitten', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Des', 'type' => 'Cat', 'img' => 'photos/Cats/Calico - Tortoiseshell/Des/male-calico-cat-hero.jpg', 'location' => 'Quezon City', 'breed' => 'Calico', 'age' => 'Old', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Luna', 'type' => 'Dog', 'img' => 'photos/Dogs/Pug - French Bulldog/Luna/hes-a-frenchie-crossed-with-a-pug-apparently-i-dont-see-the-v0-7lgn9j7it4g91.jpg', 'location' => 'Cebu City', 'breed' => 'Pug / French Bulldog', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Black', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Sophie', 'type' => 'Dog', 'img' => 'photos/Dogs/Shih Tzu - Shih Tzu Mix/Sophie/mixed-breed-or-full-shih-tzu-v0-r94r5whm1mpd1.jpg', 'location' => 'Davao City', 'breed' => 'Shih Tzu', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Shadow', 'type' => 'Cat', 'img' => 'photos/Cats/Domestic Long Hair/Shadow/images (2).jpg', 'location' => 'Baguio', 'breed' => 'Domestic Long Hair', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Black', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Nala', 'type' => 'Dog', 'img' => 'photos/Dogs/Aspin/Nala/ipagmayabang-ko-lang-ang-magkapatid-na-aspin-ko-ampopogi-eh-v0-9635pqo4g7jf1.jpg', 'location' => 'Iloilo City', 'breed' => 'Aspin', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Lily', 'type' => 'Cat', 'img' => 'photos/Cats/Puspin/Lily/c91c254c-6015-4adb-8c77-f631ac79ab35.jpg', 'location' => 'Cagayan de Oro', 'breed' => 'Puspin', 'age' => '(2-4 Years Old)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Cookie', 'type' => 'Cat', 'img' =>'photos/Cats/Calico - Tortoiseshell/Cookie/cookie.jpg', 'location' => 'Bacolod', 'breed' => 'Calico', 'age' => 'Kitten', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Misty', 'type' => 'Dog', 'img' => 'photos/Dogs/Pug - French Bulldog/Misty/what-color-is-my-frenchie-v0-93050jpifkua1.jpg', 'location' => 'Manila', 'breed' => 'Pug / French Bulldog', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Fluffy', 'type' => 'Dog', 'img' => 'photos/Dogs/Shih Tzu - Shih Tzu Mix/Fluffy/what-do-you-think-he-might-be-mixed-with-v0-fk5ltk9cnnoc1.jpg', 'location' => 'Quezon City', 'breed' => 'Shih Tzu', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Cinnamon', 'type' => 'Cat', 'img' => 'photos/Cats/Domestic Long Hair/Cinnamon/80bcc2074967c77551143d1189c4aafd.jpg', 'location' => 'Cebu City', 'breed' => 'Domestic Long Hair', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Brown', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Mary', 'type' => 'Dog', 'img' => 'photos/Dogs/Aspin/Mary/103118815_3251143828270612_7380936319192119132_n.jpg', 'location' => 'Davao City', 'breed' => 'Aspin', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Snow', 'type' => 'Cat', 'img' => 'photos/Cats/Siamese Mix/Snow/images (1).jpg', 'location' => 'Baguio', 'breed' => 'Siamese Mix', 'age' => 'Kitten', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'White', 'goodWith' => ['cat']],
    ['name' => 'Kiki', 'type' => 'Cat', 'img' => 'photos/Cats/Siamese Mix/Kiki/is-she-siamese-or-mixed-breed-v0-mjl10uuzu8id1.jpg', 'location' => 'Iloilo City', 'breed' => 'Siamese Mix', 'age' => '(2-3 Years Old)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Lucy', 'type' => 'Dog', 'img' => 'photos/Dogs/Pug - French Bulldog/Lucy/just-wanted-to-show-off-our-new-family-addition-reddit-i-v0-uc9fx9olkzvh1.jpg', 'location' => 'Cagayan de Oro', 'breed' => 'Pug / French Bulldog', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Zoey', 'type' => 'Dog', 'img' => 'photos/Dogs/Shih Tzu - Shih Tzu Mix/Zoey/our-newly-adopted-pup-v0-j7z2sp7jftyh1.jpeg', 'location' => 'Bacolod', 'breed' => 'Shih Tzu', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Minnie', 'type' => 'Cat', 'img' => 'photos/Cats/Domestic Long Hair/Minnie/cr00ofwxfjv91.jpg', 'location' => 'Manila', 'breed' => 'Domestic Long Hair', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Pixie', 'type' => 'Dog', 'img' => 'photos/Dogs/Aspin/Pixie/he-knows-hes-handsome-v0-aigbh09b2hph1.jpg', 'location' => 'Quezon City', 'breed' => 'Aspin', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Sam', 'type' => 'Cat', 'img' => 'photos/Cats/Puspin/Sam/images (1).jpg', 'location' => 'Cebu City', 'breed' => 'Puspin', 'age' => 'young', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Black', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Yenyen', 'type' => 'Cat', 'img' => 'photos/Cats/Persian - Persian Mix/Yinyin/vpyobd0b24rd1.jpg', 'location' => 'Davao City', 'breed' => 'Persian', 'age' => 'Old', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'White', 'goodWith' => ['cat']],
    ['name' => 'Toffee', 'type' => 'Dog', 'img' => 'photos/Dogs/Pug - French Bulldog/Toffee/i-never-thought-i-would-have-gotten-a-pug-but-here-we-are-v0-4t4tq1lnt3xc1.jpg', 'location' => 'Baguio', 'breed' => 'Pug / French Bulldog', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Molly', 'type' => 'Dog', 'img' => 'photos/Dogs/Shih Tzu - Shih Tzu Mix/Molly/do-you-think-my-shih-tzu-is-a-mix-of-any-other-breeds-v0-m4loo0x0bqgf1.jpg', 'location' => 'Iloilo City', 'breed' => 'Shih Tzu', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Cleo', 'type' => 'Cat', 'img' => 'photos/Cats/Domestic Long Hair/Cleo/images (4).jpg', 'location' => 'Cagayan de Oro', 'breed' => 'Domestic Long Hair', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Black', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Chase', 'type' => 'Dog', 'img' => 'photos/Dogs/Aspin/Chase/ang-hirap-nila-kuhanan-ng-picture-v0-r5meuvly2ulh1.jpg', 'location' => 'Bacolod', 'breed' => 'Aspin', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Brown', 'goodWith' => ['dog', 'cat']],
    ['name' => 'Stefan', 'type' => 'Cat', 'img' => 'photos/Cats/Siamese Mix/Stefan/can-cats-look-like-this-without-having-siamese-in-their-v0-fzsv9ajhtjbd1.jpg', 'location' => 'Manila', 'breed' => 'Siamese Mix', 'age' => '4 Years Old', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Zyn', 'type' => 'Cat', 'img' => 'photos/Cats/Siamese Mix/Zyn/is-my-kitten-siamese-mixed-v0-9iqgk7di3wle1.jpeg', 'location' => 'Quezon City', 'breed' => 'Siamese Mix', 'age' => '3 Years Old', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Ginger', 'type' => 'Dog', 'img' => 'photos/Dogs/Chihuahua _ Chihuahua Mix/Ginger/remembering-bella-my-forever-best-friend-9-11-2011-3-20-2026-v0-xbg6fco9k4yh1.jpeg', 'location' => 'Cebu City', 'breed' => 'Chihuahua', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['dog']],
    ['name' => 'Ferscia', 'type' => 'Dog', 'img' => 'photos/Dogs/Chihuahua _ Chihuahua Mix/Ferscia/xs6fqd923wyh1.jpeg', 'location' => 'Davao City', 'breed' => 'Chihuahua', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['dog']],
    ['name' => 'Mimi', 'type' => 'Cat', 'img' => 'photos/Cats/Persian - Persian Mix/Mimi/yvb49wq4eita1.jpg', 'location' => 'Baguio', 'breed' => 'Persian', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'White', 'goodWith' => ['cat']],
    ['name' => 'Winter', 'type' => 'Dog', 'img' => 'photos/Dogs/Chihuahua _ Chihuahua Mix/Winter/next-week-i-get-this-little-angel-and-i-can-hardly-wait-he-v0-fcor8xokvnia1.jpg', 'location' => 'Iloilo City', 'breed' => 'Chihuahua', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['dog']],
    ['name' => 'Fery', 'type' => 'Cat', 'img' => 'photos/Cats/Persian - Persian Mix/Fery/persian-cat-up-for-adoption-v0-ng3k1qne82wh1.jpg', 'location' => 'Cagayan de Oro', 'breed' => 'Persian', 'age' => '2 Years Old', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'White', 'goodWith' => ['cat']],
    ['name' => 'Vinz', 'type' => 'Cat', 'img' => 'photos/Cats/Siamese Mix/Vinz/can-my-cat-be-a-half-siamese-she-looks-like-a-full-siamese-v0-who16eeapd1d1.jpg', 'location' => 'Bacolod', 'breed' => 'Siamese Mix', 'age' => '(1-4 Years Old)', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Solar', 'type' => 'Cat', 'img' => 'photos/Cats/Persian - Persian Mix/Solar/what-kind-of-persian-cat-am-i-v0-2e3c42qryzve1.jpg', 'location' => 'Manila', 'breed' => 'Persian', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'White', 'goodWith' => ['cat']],
    ['name' => 'Owi', 'type' => 'Cat', 'img' => 'photos/Cats/Puspin/Owi/lost-my-first-puspin-cat-today-v0-cdv6nlmha7og1.jpg', 'location' => 'Quezon City', 'breed' => 'Puspin', 'age' => '1 Year Old', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat', 'dog']],
    ['name' => 'Jen', 'type' => 'Cat', 'img' => 'photos/Cats/Calico - Tortoiseshell/Jen/CalicoCat.jpg', 'location' => 'Cebu City', 'breed' => 'Calico', 'age' => '(4-7 Years Old)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Nightmare', 'type' => 'Dog', 'img' => 'photos/Dogs/Chihuahua _ Chihuahua Mix/Nightmare/found-black-chihuahua-v0-5jhtpyi36uz51.jpg', 'location' => 'Davao City', 'breed' => 'Chihuahua', 'age' => '(3-8 Years Old)', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Black', 'goodWith' => ['dog']],
    ['name' => 'Orange', 'type' => 'Cat', 'img' => 'photos/Cats/Persian - Persian Mix/Orange/is-this-beautiful-boy-a-persian-v0-xylw284skq1c1.jpg', 'location' => 'Baguio', 'breed' => 'Persian', 'age' => '(3-8 years)', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Brown', 'goodWith' => ['cat']],
    ['name' => 'Stella', 'type' => 'Cat', 'img' => 'photos/Cats/Calico - Tortoiseshell/Stella/old-calico-cat_Sonja-Kalee_Pixabay.jpg', 'location' => 'Iloilo City', 'breed' => 'Calico', 'age' => '5 Years Old', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['cat']],
    ['name' => 'Coco', 'type' => 'Dog', 'img' => 'photos/Dogs/Beagle - Beagle Mix/Coco/beagle-pups-are-the-cutest-v0-whqn5vem6pie1.jpg', 'location' => 'Baguio', 'breed' => 'Beagle', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['dog']],
    ['name' => 'Daisy', 'type' => 'Dog', 'img' => 'images/pet/daisy.jpg', 'location' => 'Cebu City', 'breed' => 'Beagle', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['dog']],
    ['name' => 'Oreo', 'type' => 'Dog', 'img' => 'photos/Dogs/Beagle - Beagle Mix/Oreo/beagle-puppy-advice-v0-g1ykaugqrvzf1.jpg', 'location' => 'Manila', 'breed' => 'Beagle', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['dog']],
    ['name' => 'Willow', 'type' => 'Dog', 'img' => 'images/pet/willow.jpg', 'location' => 'Cagayan de Oro', 'breed' => 'Beagle', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['dog']],
    ['name' => 'Bambi', 'type' => 'Dog', 'img' => 'photos/Dogs/Beagle - Beagle Mix/Bambi/meet-banshee-v0-5t5obychhtvh1.jpg', 'location' => 'Baguio', 'breed' => 'Beagle', 'age' => 'Puppy', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['dog']],
    ['name' => 'Bobs', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Californian Rabbit Mix/Bobs/what-breed-is-she-v0-ye8udra0y28h1.jpg', 'location' => 'Quezon City', 'breed' => 'Californian Rabbit Mix', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Large', 'color' => 'Mixed', 'goodWith' => ['rabbit']],
    ['name' => 'Pennu', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Dutch Rabbit/Pennu/IMG_1566.jpg', 'location' => 'Cebu City', 'breed' => 'Dutch Rabbit', 'age' => 'Baby', 'gender' => 'Female', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['rabbit']],
    ['name' => 'Nakba', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Holland Lop _ Lop Mix/Nakba/just-adopted-a-holland-lop-his-name-is-honey-v0-j8gdzen5ftjd1.jpg', 'location' => 'Davao City', 'breed' => 'Holland Lop', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['rabbit', 'cat']],
    ['name' => 'Jasper', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/New Zealand White/Jasper/breed-id-ive-been-assuming-new-zealand-v0-fw7qb76ao1og1.png', 'location' => 'Baguio', 'breed' => 'New Zealand White Mix', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Large', 'color' => 'White', 'goodWith' => ['rabbit']],
    ['name' => 'Mango', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Lionhead _ Lionhead Mix/Mango/how-do-you-groom-your-lionhead-v0-j14eq0uo68nc1.jpg', 'location' => 'Iloilo City', 'breed' => 'Lionhead', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['rabbit', 'cat']],
    ['name' => 'Ruby', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Californian Rabbit Mix/Ruby/himalayan-or-californian-rabbit-v0-75mu7v14amzg1.jpg', 'location' => 'Cagayan de Oro', 'breed' => 'Californian Rabbit Mix', 'age' => 'Baby', 'gender' => 'Female', 'size' => 'Large', 'color' => 'Mixed', 'goodWith' => ['rabbit']],
    ['name' => 'Pipe', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Dutch Rabbit/Pipe/Picture/20260930_173028.jpg', 'location' => 'Bacolod', 'breed' => 'Dutch Rabbit', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Medium', 'color' => 'Mixed', 'goodWith' => ['rabbit']],
    ['name' => 'Cinna', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Holland Lop _ Lop Mix/Cinna/holland-lop-or-mini-lop-v0-0jk2dsa6677f1.jpg', 'location' => 'Manila', 'breed' => 'Holland Lop', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['rabbit', 'cat']],
    ['name' => 'Louie', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/New Zealand White/Louie/my-new-zealand-white-rabbit-v0-jl3eqlthgr1g1.jpeg', 'location' => 'Quezon City', 'breed' => 'New Zealand White Mix', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Large', 'color' => 'White', 'goodWith' => ['rabbit']],
    ['name' => 'Olive', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Lionhead _ Lionhead Mix/Olive/vf89fz7uu1ee1.jpg', 'location' => 'Cebu City', 'breed' => 'Lionhead', 'age' => 'Baby', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['rabbit', 'cat']],
    ['name' => 'Polca', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Californian Rabbit Mix/Polca/himalayan-or-californian-or-something-else-v0-b665u33299591.jpg', 'location' => 'Davao City', 'breed' => 'Californian Rabbit Mix', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Large', 'color' => 'Mixed', 'goodWith' => ['rabbit']],
    ['name' => 'Bubble', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Lionhead _ Lionhead Mix/Bubble/lionheads-are-the-best-v0-7q75evg84edg1.jpg', 'location' => 'Baguio', 'breed' => 'Lionhead', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['rabbit', 'cat']],
    ['name' => 'Marshal', 'type' => 'Rabbit', 'img' => 'photos/Rabbits/Holland Lop _ Lop Mix/Marshal/my-holland-lop-is-so-small-v0-j43rtzbd41je1.jpg', 'location' => 'Iloilo City', 'breed' => 'Holland Lop', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['rabbit', 'cat']],
    ['name' => 'Latte', 'type' => 'Bird', 'img' => 'images/pet/Latte.jpg', 'location' => 'Manila', 'breed' => 'Cockatiel', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Chai', 'type' => 'Bird', 'img' => 'photos/Birds/African Lovebird/Chai/dont-trust-this-cuteness-shes-pure-evil-im-a-new-lovebird-v0-qq6lft5892m81.jpg', 'location' => 'Quezon City', 'breed' => 'African Lovebird', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Merry', 'type' => 'Bird', 'img' => 'photos/Birds/Eurasian Tree Sparrow/Merry/some-juvenile-eurasian-tree-sparrows-some-others-i-saw-today-v0-tiqo1w35g4ye1.jpg', 'location' => 'Cebu City', 'breed' => 'Eurasian Tree Sparrow (Maya)', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['bird']],
    ['name' => 'Ducky', 'type' => 'Bird', 'img' => 'photos/Birds/Green-cheeked Conure/Ducky/looking-to-rehome-my-precious-green-cheek-conure-details-in-v0-vkdbdjil81ba1.jpg', 'location' => 'Baguio', 'breed' => 'Green-cheeked Conure', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Abby', 'type' => 'Bird', 'img' => 'photos/Birds/Budgerigar (Budgie)/Abby/unexpectedly-adopted-my-first-budgie-looking-for-advice-v0-tum08zc2ywn91.jpg', 'location' => 'Iloilo City', 'breed' => 'Budgerigar (Budgie)', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Mebo', 'type' => 'Bird', 'img' => 'photos/Birds/Cockatiel/Mebo/are-my-cockatiels-male-or-female-v0-h9e0tzbmr7zh1.jpeg', 'location' => 'Cagayan de Oro', 'breed' => 'Cockatiel', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Nolla', 'type' => 'Bird', 'img' => 'photos/Birds/African Lovebird/Nolla/my-beautiful-lovebird-v0-3wereoeb6qog1.jpg', 'location' => 'Bacolod', 'breed' => 'African Lovebird', 'age' => 'Baby', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Oliver', 'type' => 'Bird', 'img' => 'photos/Birds/Eurasian Tree Sparrow/Oliver/eurasian-tree-sparrow-v0-v0pktv8fusnc1.jpg', 'location' => 'Manila', 'breed' => 'Eurasian Tree Sparrow (Maya)', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['bird']],
    ['name' => 'Nona', 'type' => 'Bird', 'img' => 'photos/Birds/Green-cheeked Conure/Nona/lost-my-10-year-old-green-cheek-conure-v0-bzhv3ah6bdse1.jpg', 'location' => 'Cebu City', 'breed' => 'Green-cheeked Conure', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Matcha', 'type' => 'Bird', 'img' => 'photos/Birds/Budgerigar (Budgie)/Matcha/i-just-got-this-new-budgie-and-was-told-it-was-a-female-but-v0-fy4gu8uq2a281.jpg', 'location' => 'Davao City', 'breed' => 'Budgerigar (Budgie)', 'age' => 'Baby', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Sonny', 'type' => 'Bird', 'img' => 'photos/Birds/Cockatiel/Sonny/here-to-demand-attention-again-v0-8ffh02c8o7zh1.jpeg', 'location' => 'Baguio', 'breed' => 'Cockatiel', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Dada', 'type' => 'Bird', 'img' => 'photos/Birds/African Lovebird/Dada/new-love-bird-anyone-can-tell-me-which-species-would-love-v0-0i3kf338vnse1.jpg', 'location' => 'Iloilo City', 'breed' => 'African Lovebird', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Nana', 'type' => 'Bird', 'img' => 'photos/Birds/Green-cheeked Conure/Nana/rehoming-my-green-cheeked-conure-v0-lph0bhhoy9eh1.jpg', 'location' => 'Manila', 'breed' => 'Green-cheeked Conure', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Water', 'type' => 'Bird', 'img' => 'photos/Birds/Budgerigar (Budgie)/Water/goodbye-nimbus-v0-35vp6wdxb3zh1.jpeg', 'location' => 'Quezon City', 'breed' => 'Budgerigar (Budgie)', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Mixed', 'goodWith' => ['bird']],
    ['name' => 'Shine', 'type' => 'Bird', 'img' => 'photos/Birds/Eurasian Tree Sparrow/Shine/eurasian-tree-sparrow-v0-4d8bpuqlmwlc1.jpg', 'location' => 'Baguio', 'breed' => 'Eurasian Tree Sparrow (Maya)', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['bird']],
    ['name' => 'Peanut', 'type' => 'Hamster', 'img' => 'photos/Hamster/Syrian Hamster/Peanut/which-type-of-syrian-hamster-v0-mmvtedeh85ag1.jpg', 'location' => 'Manila', 'breed' => 'Syrian Hamster', 'age' => 'Young', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['alone']],
    ['name' => 'Mochi', 'type' => 'Hamster', 'img' => 'photos/Hamster/Winter White Dwarf Hamster/Mochi/is-she-a-winter-white-or-a-campbell-v0-dyxm2mdarrzb1.jpg', 'location' => 'Quezon City', 'breed' => 'Winter White Dwarf Hamster', 'age' => 'Baby', 'gender' => 'Female', 'size' => 'Small', 'color' => 'White', 'goodWith' => ['hamster']],
    ['name' => 'Biscuit', 'type' => 'Hamster', 'img' => 'photos/Hamster/Campbell_s Dwarf Hamster/Biscuit/what-type-of-dwarf-hamster-is-this-v0-7zrovh3cupzf1.jpg', 'location' => 'Cebu City', 'breed' => 'Campbell\'s Dwarf Hamster', 'age' => 'Adult', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['hamster']],
    ['name' => 'Hazel', 'type' => 'Hamster', 'img' => 'photos/Hamster/Roborovski Dwarf Hamster/Hazel/ancient-2-5-year-old-robo-with-tumor-v0-qgnovu2xm92d1.jpg', 'location' => 'Davao City', 'breed' => 'Roborovski Dwarf Hamster', 'age' => 'Young', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['hamster']],
    ['name' => 'Pebble', 'type' => 'Hamster', 'img' => 'photos/Hamster/Chinese Hamster/Pebble/chinese-dwarf-appreciation-post-v0-i9mvik73xufe1.jpg', 'location' => 'Baguio', 'breed' => 'Chinese Hamster', 'age' => 'Adult', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['alone']],
    ['name' => 'Tater', 'type' => 'Hamster', 'img' => 'photos/Hamster/Syrian Hamster/Tater/syrians-or-dwarfs-v0-fu52bcr0sdgd1.jpg', 'location' => 'Iloilo City', 'breed' => 'Syrian Hamster', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['alone']],
    ['name' => 'Nutmeg', 'type' => 'Hamster', 'img' => 'photos/Hamster/Winter White Dwarf Hamster/Nutmeg/new-to-hamsters-need-help-i-got-a-winter-white-dwarf-v0-mg65jj4li6891.jpg', 'location' => 'Cagayan de Oro', 'breed' => 'Winter White Dwarf Hamster', 'age' => 'Young', 'gender' => 'Female', 'size' => 'Small', 'color' => 'White', 'goodWith' => ['hamster']],
    ['name' => 'Sesame', 'type' => 'Hamster', 'img' => 'photos/Hamster/Campbell_s Dwarf Hamster/Sesame/does-anyone-know-what-kind-of-my-dwarf-my-ham-is-v0-ejvu91yce48f1.jpg', 'location' => 'Bacolod', 'breed' => 'Campbell\'s Dwarf Hamster', 'age' => 'Baby', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['hamster']],
    ['name' => 'Churro', 'type' => 'Hamster', 'img' => 'photos/Hamster/Roborovski Dwarf Hamster/Churro/the-tiniest-of-babies-is-she-a-russian-dwarf-like-i-was-told-v0-bf08oxe3ajt81.jpg', 'location' => 'Manila', 'breed' => 'Roborovski Dwarf Hamster', 'age' => 'Adult', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['hamster']],
    ['name' => 'Kiwi', 'type' => 'Hamster', 'img' => 'photos/Hamster/Chinese Hamster/Kiwi/never-seen-a-white-chinese-dwarf-hamster-until-today-she-is-v0-xxullclu6on91.jpg', 'location' => 'Quezon City', 'breed' => 'Chinese Hamster', 'age' => 'Young', 'gender' => 'Female', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['alone']],
    ['name' => 'Gizmo', 'type' => 'Hamster', 'img' => 'photos/Hamster/Syrian Hamster/Gizmo/my-big-fat-syrian-hamster-v0-q40sitihmd8b1.jpg', 'location' => 'Cebu City', 'breed' => 'Syrian Hamster', 'age' => 'Baby', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['alone']],
    ['name' => 'Dumpling', 'type' => 'Hamster', 'img' => 'photos/Hamster/Winter White Dwarf Hamster/Dumpling/is-my-russian-dwarf-hybrid-hamster-more-winter-white-v0-kafa6l8rcnzc1.jpg', 'location' => 'Davao City', 'breed' => 'Winter White Dwarf Hamster', 'age' => 'Adult', 'gender' => 'Female', 'size' => 'Small', 'color' => 'White', 'goodWith' => ['hamster']],
    ['name' => 'Acorn', 'type' => 'Hamster', 'img' => 'photos/Hamster/Campbell_s Dwarf Hamster/Acorn/would-anyone-be-able-to-tell-me-what-kind-of-hamster-my-v0-yrem6qhg5qkb1.jpg', 'location' => 'Baguio', 'breed' => 'Campbell\'s Dwarf Hamster', 'age' => 'Senior', 'gender' => 'Male', 'size' => 'Small', 'color' => 'Brown', 'goodWith' => ['hamster']],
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
        $photosRoot . DIRECTORY_SEPARATOR . 'rabbits',
        $photosRoot . DIRECTORY_SEPARATOR . 'birds',
        $photosRoot . DIRECTORY_SEPARATOR . 'hamster',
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
                'img' => preg_replace('/^(?:\.\.\/)*photos\//', '', $dbp['photo'] ?: '../photos/BROWSE%20PAGE/BELLA.jpg'),
                'location' => $normalizePetLocation($dbp['location'] ?? ''),
                'breed' => $dbp['breed'] ?: 'Mixed Breed',
                'age' => $dbp['age'] ?: 'Adult',
                'gender' => $dbp['gender'] ?: 'Female',
                'status' => strtolower(trim((string)($dbp['status'] ?? 'available'))),
            ];
            // Pass through filter attributes when the database provides them
            if (!empty($dbp['size'])) $entry['size'] = $dbp['size'];
            if (!empty($dbp['color'])) $entry['color'] = $dbp['color'];
            $dbGoodWith = $dbp['goodWith'] ?? ($dbp['good_with'] ?? '');
            if (!empty($dbGoodWith)) {
                // Same rules as normalizeGoodWith() in Browse_page.html: lowercase, singular, no duplicates.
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

    $adoptedPetNames = array_fill_keys(array_map('strtolower', db_get_adopted_pet_names()), true);
    foreach ($pets as &$pet) {
        if (isset($adoptedPetNames[strtolower(trim($pet['name']))])) {
            $pet['status'] = 'adopted';
        }
    }
    unset($pet);

    $availableImageLookup = array_fill_keys(array_map('strtolower', $availableImages), true);
    foreach ($pets as &$pet) {
        $imgClean = preg_replace('/^(?:\.\.\/)*photos\//', '', $pet['img']);
        $imagePath = '../photos/' . implode('/', array_map('rawurlencode', explode('/', $imgClean)));
        if (isset($availableImageLookup[strtolower($imagePath)])) {
            $pet['img'] = $imagePath;
        } else {
            // Fallback resolution using db_resolve_pet_photo if available
            if (function_exists('db_resolve_pet_photo')) {
                $resolved = db_resolve_pet_photo($pet['name'], true);
                $pet['img'] = $resolved;
            } else {
                $pet['img'] = '../photos/BROWSE%20PAGE/BELLA.jpg';
            }
        }
    }
    unset($pet);

    header('Content-Type: application/json');
    echo json_encode([
        'pets' => $pets,
        'availableImages' => $availableImages
    ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

header('Location: ../Html/Browse_page.html');
exit;