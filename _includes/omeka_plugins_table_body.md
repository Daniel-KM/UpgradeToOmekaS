<tbody class="list">
{%- if page.lang == 'fr' -%}
    {%- assign t_downloads = 'Téléchargements' -%}
    {%- assign t_tags = 'Tags Git' -%}
    {%- assign t_releases = 'Versions' -%}
    {%- assign t_stars = 'Étoiles' -%}
    {%- assign t_forks = 'Dérivés' -%}
    {%- assign t_watchers = 'Abonnés' -%}
    {%- assign t_issues = 'Tickets ouverts/total' -%}
    {%- assign t_prs = 'Demandes de fusion ouvertes/total' -%}
    {%- assign t_fork = 'Dérivé' -%}
    {%- assign t_fork_of = 'dérivé de' -%}
    {%- assign t_open_repository = 'Ouvrir le dépôt dans un nouvel onglet' -%}
    {%- assign t_own_commits = 'commits propres' -%}
    {%- assign t_archived = 'Archivé' -%}
    {%- assign t_gone = 'Disparu' -%}
{%- else -%}
    {%- assign t_downloads = 'Downloads' -%}
    {%- assign t_tags = 'Git tags' -%}
    {%- assign t_releases = 'Releases' -%}
    {%- assign t_stars = 'Stars' -%}
    {%- assign t_forks = 'Forks' -%}
    {%- assign t_watchers = 'Watchers' -%}
    {%- assign t_issues = 'Issues open/total' -%}
    {%- assign t_prs = 'Pull requests open/total' -%}
    {%- assign t_fork = 'Fork' -%}
    {%- assign t_fork_of = 'fork of' -%}
    {%- assign t_open_repository = 'Open the repository in a new tab' -%}
    {%- assign t_own_commits = 'own commits' -%}
    {%- assign t_archived = 'Archived' -%}
    {%- assign t_gone = 'Gone' -%}
{%- endif -%}
{% for addon in site.data.omeka_plugins %}
    {% if addon['Name'] %}
    <tr{% if addon['Status'] and addon['Status'] != '' %} class="addon-inactive"{% elsif addon['Fork source'] and addon['Fork source'] != '' %} class="addon-fork"{% endif %}>
        <td>
        {% unless addon['Name'] == nil %}
            <span class="addon-title">
                <a href="{{ addon['Url'] }}" class="link addon-link addon-details">{{ addon['Name'] }}</a>
                <a href="{{ addon['Url'] }}" class="addon-external" target="_blank" rel="noopener" title="{{ t_open_repository }}" aria-label="{{ t_open_repository }}"><svg viewBox="0 0 16 16" width="1em" height="1em" aria-hidden="true"><path fill="currentColor" d="M9 2h5v5h-1.5V4.6L7.3 9.8 6.2 8.7l5.2-5.2H9V2zM3 4h4v1.5H3.5v7h7V9H12v4.5a.5.5 0 0 1-.5.5h-9a.5.5 0 0 1-.5-.5v-9A.5.5 0 0 1 3 4z"/></svg></a>
            </span>
            <span class="addon-repo" hidden>{{ addon['Url'] | split: '/' | last }} {{ addon['Directory name'] }}</span>
            {%- if addon['Fork source'] and addon['Fork source'] != '' -%}
                {%- assign fork_account = addon['Url'] | remove: 'https://github.com/' | remove: 'https://gitlab.com/' | split: '/' | first -%}
                <span class="addon-status">{{ t_fork }} ({{ fork_account }})</span>
                {%- assign fork_source_path = addon['Fork source'] | remove: 'https://github.com/' | remove: 'https://gitlab.com/' -%}
                <span class="addon-fork-source">↳ {{ t_fork_of }} <a href="{{ addon['Fork source'] }}">{{ fork_source_path }}</a>
                {%- if addon['Fork commits'] and addon['Fork commits'] != '' -%}, +{{ addon['Fork commits'] }} {{ t_own_commits }}{%- endif -%}
                </span>
            {%- endif -%}
            {%- if addon['Status'] and addon['Status'] != '' -%}
                <span class="addon-status">{%- if addon['Status'] == 'Archived' -%}{{ t_archived }}{%- elsif addon['Status'] == 'Gone' -%}{{ t_gone }}{%- else -%}{{ addon['Status'] }}{%- endif -%}</span>
            {%- endif -%}
        {% endunless %}
        </td>
        <td>
        {% unless addon['Name'] == nil %}
            {% unless addon['Author'] == nil %}
                {% assign account_name = addon['Url'] | remove: 'https://github.com/' | remove: 'https://gitlab.com/' | split: '/' | first %}
                {% assign account_url = addon['Url'] | split: account_name | first | append: account_name %}
                <a href="{{ account_url }}" class="link addon-author">{{ addon['Author'] | xml_escape }}</a>
            {% endunless %}
            {% if addon['License'] and addon['License'] != '' %}
                <br/><span class="addon-license">{{ addon['License'] | xml_escape }}</span>
            {% endif %}
        {% endunless %}
        </td>
        <td class="addon-updated">
            {% if addon['Last update'] %}
                {{ addon['Last update'] | slice: 0, 10 }}
            {% endif %}
            {% if addon['Last version'] and addon['Last version'] != '' %}
                    <br/>
                {% assign version = addon['Last version'] %}
                (v. {%- include addon_version.md version=version -%})
            {% endif %}
        </td>
        <td class="addon-target">
            {%- if addon['Omeka target'] and addon['Omeka target'] != '' -%}
                <span>{{ addon['Omeka target'] }}</span>
            {%- elsif addon['Omeka min'] and addon['Omeka min'] != '' -%}
                <span>{{ addon['Omeka min'] }}</span>
            {%- endif -%}
            {%- if addon['Omeka.org'] and addon['Omeka.org'] != '' -%}
                <span class="addon-omeka-org" title="Omeka.org">{{ addon['Omeka.org'] }}</span>
            {%- endif -%}
            {%- if addon['Upgradable'] and addon['Upgradable'] != '' -%}
                <span class="addon-upgradable" title="Upgradable">{{ addon['Upgradable'] }}</span>
            {%- endif -%}
        </td>
        <td class="addon-tags">{{ addon['Tags'] | replace: ',', ', ' }}</td>
        <!--
        <td class="addon-required">{{ addon['Required plugins'] | replace: ',', ',<br />' }}</td>
        <td class="addon-required">{{ addon['Optional plugins'] | replace: ',', ',<br />' }}</td>
        -->
        <td class="addon-description">{{ addon['Description']  | xml_escape }}</td>
        {% include addon_stats_cell.md %}
    </tr>
    {% endif %}
{% endfor %}
</tbody>
