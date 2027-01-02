<nav {{ $attributes->class('em-tabs') }} x-data="sectionTabs"
     @scroll.window="trackSection()" @hashchange.window="trackSection()" @resize.window="trackSection()">
    {{ $slot }}
</nav>
