<?php

namespace App\Services;

use App\Models\AmcData;
use App\Models\Movie;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MovieService {

    public function searchMovie(string $searchTerm): ?array {
        try {
            $tmdbResponse = Http::timeout(10)->get('https://api.themoviedb.org/3/search/movie', ['api_key' => env('TMDB_API_KEY'), 'query' => $searchTerm, 'language' => 'en-US',]);
            $tmdbResponse->throw();
            $tmdbData = $tmdbResponse->json();
            $tmdbMovie = $tmdbData['results'][0] ?? null;
            if (!$tmdbMovie) {
                return ['title' => $searchTerm];
            }
            $tmdbId = $tmdbMovie['id'] ?? null;
            $imdbId = null;
            $omdbData = null;
            if ($tmdbId) {
                $detailsResponse = Http::timeout(10)->get("https://api.themoviedb.org/3/movie/{$tmdbId}", ['api_key' => env('TMDB_API_KEY'), 'language' => 'en-US', 'append_to_response' => 'external_ids',]);
                if ($detailsResponse->successful()) {
                    $detailsData = $detailsResponse->json();
                    $imdbId = $detailsData['external_ids']['imdb_id'] ?? null;
                }
            }
            if ($imdbId) {
                $omdbResponse = Http::timeout(10)->get('https://www.omdbapi.com/', ['apikey' => env('OMDB_API_KEY'), 'i' => $imdbId,]);
                if ($omdbResponse->successful()) {
                    $data = $omdbResponse->json();
                    if (($data['Response'] ?? 'False') === 'True') {
                        $omdbData = $data;
                    }
                }
            }
            $rottenTomatoes = null;
            if ($omdbData) {
                $rottenTomatoes = collect($omdbData['Ratings'] ?? [])->firstWhere('Source', 'Rotten Tomatoes')['Value'] ?? null;
            }
            $movieData = ['title' => $omdbData['Title'] ?? $tmdbMovie['title'] ?? $searchTerm, 'description' => $omdbData['Plot'] ?? $tmdbMovie['overview'] ?? null, 'tomato' => $rottenTomatoes, 'imdb' => $omdbData['imdbRating'] ?? null, 'image' => ($omdbData['Poster'] ?? 'N/A') !== 'N/A' ? $omdbData['Poster'] : (!empty($tmdbMovie['poster_path']) ? 'https://image.tmdb.org/t/p/w500' . $tmdbMovie['poster_path'] : null), 'trailer' => null, 'rating' => $omdbData['Rated'] ?? null, 'year' => $omdbData['Year'] ?? (!empty($tmdbMovie['release_date']) ? substr($tmdbMovie['release_date'], 0, 4) : null), 'genre' => $omdbData['Genre'] ?? null, 'runtime' => $omdbData['Runtime'] ?? null, 'services' => null, 'releaseDate' => $omdbData['Released'] ?? $tmdbMovie['release_date'] ?? null, 'tmdbId' => $tmdbId, 'imdbId' => $imdbId,];
            $titleCount = AmcData::select('*')->where('title', 'LIKE', "%{$searchTerm}%")->orWhere('title', 'LIKE', "%{$movieData['title']}%")->count();
            $movieData['amc'] = $titleCount >= 1;
            return $movieData;
        } catch (Exception $e) {
            Log::error('Error fetching movie: ' . $e->getMessage());
            return ['title' => $searchTerm];
        }
    }

    public function getRefreshedMovieData(Movie $movie): Movie {
        if ($movieData = $this->searchMovie($movie->search_term ?? $movie->title)) {
            $movie->title = $movieData['title'] ?? $movie->title;
            $movie->description = $movieData['description'] ?? $movie->description;
            $movie->tomato = $movieData['tomato'] ?? $movie->tomato;
            $movie->imdb = $movieData['imdb'] ?? $movie->imdb;
            $movie->poster_url = $movieData['image'] ??  $movie->poster_url;
            $movie->trailer_url = $movieData['trailer'] ?? $movie->trailer_url;
            $movie->rating = $movieData['rating'] ?? $movie->rating;
            $movie->year = $movieData['year'] ?? $movie->year;
            $movie->genre = $movieData['genre'] ?? $movie->genre;
            $movie->runtime = $movieData['runtime'] ?? $movie->runtime;
            $movie->services = $movieData['services'] ?? $movie->services;
            $movie->release_date = $movieData['releaseDate'] ?? $movie->release_date;
            $movie->amc = $movieData['amc'] ?? 0;
        }

        $releaseDate = $movie->release_date;
        if (null !== $releaseDate && !$movie->released) {
            $movie->released = strtotime($releaseDate) < strtotime("today");
        }

        return $movie;
    }
}
