import { Button, SelectControl, Spinner, ToolbarGroup, ToolbarButton, Placeholder, ExternalLink, PanelBody, SearchControl } from '@wordpress/components';
import { getBlockType } from '@wordpress/blocks';
import { useState, useEffect, useRef, useMemo, useCallback } from '@wordpress/element';
import { useBlockProps, BlockControls, InspectorControls } from '@wordpress/block-editor';
import { __, _n, sprintf } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
import apiFetch from '@wordpress/api-fetch';
import { debounce } from '@wordpress/compose';
import { addQueryArgs } from '@wordpress/url';
import "./editor.scss";

/**
 * A chart as the block keeps it, from the summary the REST routes give
 *
 * @param {Object} summary A chart summary, from the list of charts or asked for by ID
 * @return {Object} id, title, subtitle, type, and the address and size of the chart's image
 */
function toChart( summary ) {
    return {
        id: summary.id,
        title: decodeEntities( summary.title || '-' ),
        subtitle: decodeEntities( summary.subtitle || '' ),
        width: summary.width,
        height: summary.height,
        type: summary.type || '',
        src: summary.url || ''
    };
}

export default function Edit( { attributes, setAttributes } ) {
    // State
    const [ results, setResults ] = useState( [] );
    const [ search, setSearch ] = useState( '' );
    const [ postsAvailable, setPostsAvailable ] = useState( false );
    const [ available, setAvailable ] = useState( 0 );
    const [ loaded, setLoaded ] = useState( false );
    const [ selectedChart, setSelectedChart ] = useState( null );
    const [ adminUrl, setAdminUrl ] = useState( null );
    const [ imageSupport, setImageSupport ] = useState( false );
    const [ loadProblem, setLoadProblem ] = useState( false );
    const [ page, setPage ] = useState( 1 );
    const [ loadingMore, setLoadingMore ] = useState( false );
    const resultsRef = useRef( null );

    // Counts the first page requests, each of which starts a new list
    const listRequest = useRef( 0 );

    // URLs
    // The address of wp-admin is the one WordPress gives, it isn't always the site address with /wp-admin on the end
    // Until it has arrived there are no links, a link to nowhere would be worse
    const newUrl     = adminUrl ? addQueryArgs( `${ adminUrl }post-new.php`, { post_type: 'm-chart' } ) : '';
    const editUrl    = adminUrl ? addQueryArgs( `${ adminUrl }post.php`, { post: attributes.chartId, action: 'edit' } ) : '';
    const optionsUrl = `/m-chart/v1/options`;

    // Blockprops
    const blockProps = useBlockProps( { className: 'm-chart-block-chart-selector' } );

    // Cache-busting query param so regenerated chart images aren't served stale
    // Set once per block instance, a new value on every render would download every image again
    const [ cacheBuster ] = useState( () => `?cache=${performance.now()}` );

    // Get option settings
    const fetchOptions = () => {
        apiFetch( { path: optionsUrl } ).then( result => {
            setImageSupport( result.image_support );
            setAdminUrl( result.admin_url );
            setPostsAvailable( result.posts_available );
        } );
    };

    // Get a single chart
    const getChart = ( id ) => {
        apiFetch( { path: `/m-chart/v1/chart/${ id }` } ).then( result => {
            setSelectedChart( toChart( result ) );
        } ).catch( () => {} );
    };

    // Stable across renders so the debounced search closure doesn't go stale
    const getCharts = useCallback( ( value, getPage = 1 ) => {
        // A first page replaces the list, so it supersedes every request made before it
        // A later page belongs to the list it was requested for
        if ( getPage === 1 ) {
            listRequest.current++;
        }

        const requestId = listRequest.current;

        setLoadProblem( false );

        // If we're getting a subsequent page we're adding to the existing results
        if ( getPage > 1 ) {
            setLoadingMore( true );
        }

        // Build the parameters
        const params = new URLSearchParams();

        if ( value ) {
            params.set( 's', value );
        }

        if ( getPage > 1 ) {
            params.set( 'page', getPage );
        }

        const query = params.toString();

        apiFetch( { path: `/m-chart/v1/charts${ query ? '?' + query : '' }` } )
            .then(
                result => {
                    // The list was replaced while this request was in flight
                    if ( requestId !== listRequest.current ) {
                        return;
                    }

                    const newCharts = result.posts.map( toChart );

                    // Update the found value to match the current search
                    setAvailable( result.found_posts );

                    // Either append or replace the existing results
                    if ( getPage === 1 ) {
                        setResults( newCharts );
                    } else {
                        setResults( prev => [ ...prev, ...newCharts ] );
                    }

                    // The page only counts as loaded once it has arrived, so a failed one is asked for again
                    setPage( getPage );
                    setLoaded( true );
                    setLoadingMore( false );
                } ).catch( ( error ) => {
                    if ( requestId !== listRequest.current ) {
                        return;
                    }

                    // A first page that fails leaves no list for the current search
                    // A later page that fails keeps the list and the Load more button so it can be tried again
                    if ( getPage === 1 || error?.code === 'rest_no_route' ) {
                        setLoadProblem( true );
                    }

                    setLoadingMore( false );
                } );
    }, [] );

    // Debounced search
    const doSearch = useMemo(
        () => debounce( ( value ) => {
            setSearch( value );
            setPage( 1 );
            getCharts( value );
        }, 500 ),
        [ getCharts ]
    );

    // Mount-only fetch of options and the first page of charts
    useEffect( () => {
        fetchOptions();
        getCharts( search );
        // eslint-disable-next-line react-hooks/exhaustive-deps -- mount-only initial fetch
    }, [] );

    // Fetch the selected chart individually whenever chartId changes
    // Using attributes.chartId as a dependency handles the case where Gutenberg provides the saved attribute value after the initial render
    useEffect( () => {
        setSelectedChart( null );
        
        if ( attributes.chartId ) {
            getChart( parseInt( attributes.chartId, 10 ) );
        }
    }, [ attributes.chartId ] );

    // Load more charts when scrolling near the bottom of the results list
    useEffect( () => {
        const el = resultsRef.current;

        if ( ! el ) {
            return;
        }

        const handleScroll = () => {
            if ( loadingMore ) {
                return;
            }
            if ( results.length >= available ) {
                return;
            }
        
            // If we're close enough to the bottom of the list load the next page
            if ( el.scrollTop + el.clientHeight >= el.scrollHeight - 100 ) {
                getCharts( search, page + 1 );
            }
        };

        el.addEventListener( 'scroll', handleScroll );

        return () => el.removeEventListener( 'scroll', handleScroll );
        // attributes.chartId is intentional — the <ul ref> only mounts when chartId is falsy,
        // so we need to re-run when chartId toggles to (re)attach the scroll handler
    }, [ results, available, loadingMore, page, search, getCharts, attributes.chartId ] );

    // Build list of charts out of the results object
    const resultsList = results.map( ( x ) => {
        /* translators: %s: the chart's title */
        const aria = sprintf( __( 'Select chart: %s', 'm-chart' ), x.title );

        if ( ! imageSupport || ! x.src ) {
            return (
                <li className="item no-image" key={ x.id }>
                    <button type="button" className="select" onClick={ () => handleClick( x.id ) } aria-label={ aria }>
                        <div className="type">
                            <span className={ 'icon ' + x.type } aria-hidden="true"></span>
                            <h6 className="title">{ x.title }</h6>
                        </div>
                    </button>
                </li>
            );
        }

        return (
            <li className="item image" key={ x.id }>
                <button type="button" className="select" onClick={ () => handleClick( x.id ) } aria-label={ aria }>
                    <h6 className="title">{ x.title }</h6>
                    <img src={ x.src + cacheBuster } alt="" />
                </button>
            </li>
        );
    } );

    // Handle clicks on a chart in the results list
    const handleClick = ( id ) => {
        setAttributes( { chartId: id } );
        setSelectedChart( null );
    };

    // Handle user typing into the search field
    const handleSearch = ( value ) => {
        doSearch( value );
    };

    return (
        <div { ...blockProps }>
            { !! attributes.chartId &&
                <InspectorControls>
                    <PanelBody title={ __( 'Display settings', 'm-chart' ) }>
                        <SelectControl
                            label={ __( 'Show', 'm-chart' ) }
                            value={ attributes.show }
                            options={ [
                                { label: __( 'Chart', 'm-chart' ),  value: 'chart' },
                                { label: __( 'Image', 'm-chart' ),  value: 'image' },
                                { label: __( 'Table', 'm-chart' ),  value: 'table' },
                            ] }
                            onChange={ ( value ) => setAttributes( { show: value } ) }
                        />
                    </PanelBody>
                </InspectorControls>
            }
            <BlockControls>
                <ToolbarGroup className="m-chart-block">
                    { ! attributes.chartId &&
                        <ToolbarButton onClick={ () => window.open( newUrl, "_blank" ) } icon="external" disabled={ ! newUrl }>{ __( 'New chart', 'm-chart' ) }</ToolbarButton>
                    }
                    { !! attributes.chartId &&
                        <>
                            <ToolbarButton onClick={ () => window.open( editUrl, "_blank" ) } icon="external" disabled={ ! editUrl }>{ __( 'Edit chart', 'm-chart' ) }</ToolbarButton>
                            <ToolbarButton onClick={ () => handleClick( 0 ) } >{ __( 'Replace', 'm-chart' ) }</ToolbarButton>
                        </>
                    } 
                </ToolbarGroup>
            </BlockControls>
            { !! attributes.chartId ? (
                <div className="wp-block m-chart-selector">
                    { ! selectedChart ?
                        <p className="center"><Spinner /></p>
                        :
                        <div className="chart-selected">
                            { ! imageSupport || ! selectedChart.src ?
                                <div className="no-image" style={ { aspectRatio: selectedChart.width / selectedChart.height } }>
                                    <div className="type">
                                        <span className={ 'icon ' + selectedChart.type } aria-hidden="true"></span>
                                        <h5 className="title">{ selectedChart.title }</h5>
                                        { selectedChart.subtitle && (<h6 className="subtitle">{ selectedChart.subtitle }</h6>)}
                                    </div>
                                </div>    
                                :
                                <div className="image">
                                    <img className="preview" src={ selectedChart.src + cacheBuster } alt={ selectedChart.title || '' } />
                                </div>
                            }
                        </div>
                    }
                </div>
            ) : (
                <div className="wp-block m-chart-selector">
                    <Placeholder className="block-editor-m-chart-placeholder" icon={ getBlockType( 'm-chart/chart' ).icon.src } label={ __( 'M Chart', 'm-chart' ) }>
                        <div className="viewbox">
                                <>
                                    { ! loaded && ! loadProblem && (
                                        <p className="center">
                                            <Spinner />
                                        </p>
                                    ) }
                                    { loaded && ! loadProblem && postsAvailable === false && (
                                        <div>
                                            <p>
                                                { __( 'No charts found', 'm-chart' ) }<br />
                                            </p>
                                            { newUrl && (
                                                <p>
                                                    <ExternalLink href={ newUrl }>{ __( 'Create a new chart', 'm-chart' ) }</ExternalLink>
                                                </p>
                                            ) }
                                        </div>
                                    ) }
                                    { /*
                                        The search box stays when a request fails, so searching again is the way to try again
                                        Only the list gives way to the message, and that includes a first load that failed
                                    */ }
                                    { ( loadProblem || ( loaded && postsAvailable !== false ) ) && (
                                        <div className="no-chart-selected">
                                                <div className="search-box">
                                                    <SearchControl
                                                        value={ search }
                                                        placeholder={ __( 'Search by title', 'm-chart' ) }
                                                        onChange={ ( value ) => handleSearch( value ) }
                                                    />
                                                    { ! loadProblem && (
                                                        <p className="count" role="status" aria-live="polite">
                                                            {
                                                                /* translators: %d: number of charts found */
                                                                sprintf( _n( '%d chart found', '%d charts found', available, 'm-chart' ), available )
                                                            }
                                                        </p>
                                                    ) }
                                                </div>
                                                { loadProblem && (
                                                    <p role="alert">{ __( 'There was a problem loading charts', 'm-chart' ) }</p>
                                                ) }
                                                { ! loadProblem && ( resultsList.length === 0 && search.length > 1 ?
                                                    <p>{ __( 'No charts found', 'm-chart' ) }</p>
                                                    :
                                                    <ul ref={ resultsRef } className={ imageSupport ? 'results image-support' : 'results no-image-support' }>
                                                        { resultsList }
                                                        { loadingMore &&
                                                            <li className="loading-more"><Spinner /></li>
                                                        }
                                                        { ! loadingMore && results.length < available && (
                                                            <li className="load-more">
                                                                <Button
                                                                    variant="secondary"
                                                                    size="compact"
                                                                    onClick={ () => getCharts( search, page + 1 ) }
                                                                >
                                                                    { __( 'Load more results', 'm-chart' ) }
                                                                </Button>
                                                            </li>
                                                        ) }
                                                    </ul>
                                                ) }
                                            </div>
                                    ) }
                                </>
                        </div>
                    </Placeholder>
                </div>
            ) }
        </div>
    );
}; 