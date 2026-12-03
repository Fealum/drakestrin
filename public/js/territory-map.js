(() => {
    const map = document.querySelector('[data-territory-map]');
    if (!map || !window.d3) return;
    const config = JSON.parse(map.dataset.territoryMap);

    async function readGeoJson(url) {
        const response = await fetch(url);
        if (!response.ok) throw new Error('Atlas map data is unavailable.');
        return response.json();
    }

    async function showMap() {
        const [territories, territoryData, land] = await Promise.all([
            readGeoJson(config.territoriesUrl),
            readGeoJson(config.territoryDataUrl),
            readGeoJson(config.landUrl),
        ]);
        if (!territories.features.length) return;

        const width = 960;
        const height = 500;
        const projection = d3.geoOrthographic();
        const path = d3.geoPath().projection(projection);
        const regions = territories.features.filter(feature => feature.geometry);
        if (!regions.length) return;
        const tooltipData = new Map(territoryData.features.map(feature => [feature.properties.id, feature.properties]));

        const svg = d3.select(map.querySelector('[data-map-graphic]'))
            .append('svg')
            .attr('viewBox', `0 0 ${width} ${height}`)
            .attr('role', 'group')
            .attr('aria-labelledby', 'territory-map-title');

        projection.center(path.centroid(territories)).fitSize([width, height], territories);

        svg.append('g')
            .attr('id', 'landmass')
            .selectAll('path')
            .data(land.features)
            .enter()
            .append('path')
            .attr('d', path)
            .attr('class', 'map_landmass');

        svg.append('g')
            .attr('id', 'territories')
            .selectAll('path')
            .data(regions)
            .enter()
            .append('a')
            .attr('href', feature => config.territoryUrl.replace('__territory__', feature.properties.id))
            .attr('aria-label', feature => feature.properties.name)
            .append('path')
            .attr('d', path)
            .attr('class', 'map_territory');

        const tooltip = d3.select(map.querySelector('[data-map-tooltip]'));
        const format = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 });

        function positionTooltip() {
            const availableWidth = document.documentElement.clientWidth - tooltip.node().offsetWidth - 15;
            tooltip.style('left', `${Math.min(d3.event.pageX + 17, availableWidth)}px`)
                .style('top', `${d3.event.pageY - 15}px`);
        }

        svg.selectAll('.map_territory')
            .on('mouseover', feature => {
                const region = tooltipData.get(feature.properties.id);
                if (!region?.name) return;

                const squareKm = Number(region.area || 0) / 1000000;
                const population = Number(region.population || 0);
                const density = squareKm ? population / squareKm : 0;
                tooltip.node().replaceChildren();
                tooltip.append('img').attr('src', `${config.imageBaseUrl}/${region.id}.png`).attr('alt', '');
                tooltip.append('p').text(region.name);
                const statistics = tooltip.append('small');
                statistics.append('span').text(`${format.format(squareKm)} km²`);
                statistics.append('br');
                statistics.append('span').text(`${format.format(population)} EW`);
                statistics.append('br');
                statistics.append('span').text(`${format.format(density)} EW/km²`);
                tooltip.style('display', 'block');
                positionTooltip();
            })
            .on('mouseout', () => tooltip.style('display', 'none'))
            .on('mousemove', positionTooltip);

        const settlements = territoryData.features.filter((feature) => feature.geometry);

        svg.append('g')
            .attr('id', 'settlements')
            .selectAll('path')
            .data(settlements)
            .enter()
            .append('path')
            .attr('d', path.pointRadius(2.5));

        svg.append('g')
            .attr('id', 'settlement_labels')
            .selectAll('.place-label')
            .data(settlements)
            .enter()
            .append('text')
            .attr('class', (feature) => feature.properties.id === config.capitalId ? 'place-label capital' : 'place-label')
            .attr('transform', (feature) => `translate(${projection(feature.geometry.coordinates)})`)
            .attr('dx', '.35em')
            .text((feature) => feature.properties.capital);

        map.hidden = false;
        const fallback = document.getElementById('territory_children');
        if (fallback && regions.length === territories.features.length) fallback.hidden = true;
    }

    showMap().catch(error => console.warn(error));
})();
